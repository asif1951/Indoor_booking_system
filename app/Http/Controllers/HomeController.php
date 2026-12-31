<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\ClosedDate;
use App\Models\Gallery;
use App\Models\Ground;
use App\Models\Offer;
use App\Models\RecurringSlot;
use App\Services\SlotHoldService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class HomeController extends Controller
{
    /**
     * ⚡ Kom change hoy emon data (gallery / sports / ground list / price / players) koy second cache kore rakhe.
     * Admin e change korle ei shomoyer moddhe public page e dekhabe. 0 dile cache bondho.
     */
    private const STATIC_CACHE_TTL = 60;

    /** ⚡ ek request e ground list ekbar-i load hobe */
    private $groundsMemo = null;

    /**
     * "HH:MM[:SS]" -> minute (0..1439)
     */
    private function toMinutes($time): int
    {
        $parts = explode(':', substr((string) $time, 0, 5));
        return ((int) ($parts[0] ?? 0)) * 60 + (int) ($parts[1] ?? 0);
    }

    /**
     * End time start er soman/chhoto hole (midnight cross) dhore nei 24:00
     */
    private function endMinutes($start, $end): int
    {
        $s = $this->toMinutes($start);
        $e = $this->toMinutes($end);
        return $e <= $s ? 1440 : $e;
    }

    /**
     * Ekhon (Asia/Dhaka) koyta minute holo — 0..1439
     */
    private function nowMinutes(Carbon $now): int
    {
        return ((int) $now->format('G')) * 60 + (int) $now->format('i');
    }

    /**
     * ⚡ Static data cache (TTL 0 hole cache chhara direct)
     */
    /** Public gallery page — sob chobi, 24 ta kore page, shudhu thumbnail + boro url */
    public function gallery(Request $request)
    {
        abort_unless(\App\Support\Tenancy::can('gallery'), 404);
        $page = min(30, max(1, (int) $request->query('page', 1)));

        $images = Cache::remember(\App\Support\Tenancy::key('public.gallery.p' . $page), self::STATIC_CACHE_TTL, fn () => Gallery::query()
            ->latest('id')
            ->paginate(24, ['*'], 'page', $page)
            ->through(fn ($g) => ['id' => $g->id, 'title' => $g->title, 'url' => $g->url, 'thumb' => $g->thumb_url])
            ->setPath(route('gallery')));

        return Inertia::render('PublicGallery', ['images' => $images]);
    }

    private function remember(string $key, \Closure $callback)
    {
        if (self::STATIC_CACHE_TTL <= 0) {
            return $callback();
        }
        return Cache::remember(\App\Support\Tenancy::key($key), self::STATIC_CACHE_TTL, $callback);
    }

    /**
     * 🔒 Browser er hold token (header theke). Nijer hold nijer kache "On hold" dekhabe na.
     */
    private function holdToken(Request $request): ?string
    {
        $t = trim((string) $request->header('X-Hold-Token', ''));
        return $t !== '' ? substr($t, 0, 100) : null;
    }

    /**
     * ⚡ Active ground list (id, name, location, players) — cache kora, sort order onujayi
     * (notun cache key: purono cache e players chhilo na)
     */
    private function activeGrounds()
    {
        if ($this->groundsMemo !== null) {
            return $this->groundsMemo;
        }

        return $this->groundsMemo = $this->remember('home.grounds.v3', fn () => Ground::where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'name', 'location', 'players']));
    }

    /**
     * Active ground gulor distinct location list (backend theke dropdown er jonno)
     */
    private function locationList($grounds): array
    {
        return $grounds
            ->pluck('location')
            ->map(fn ($l) => trim((string) $l))
            ->filter(fn ($l) => $l !== '')
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * Request er location valid kina check kore (na hole '' = shob location)
     */
    private function resolveLocation($raw, array $locations): string
    {
        $loc = trim((string) $raw);
        return $loc !== '' && in_array($loc, $locations, true) ? $loc : '';
    }

    /**
     * Settings table er "default_players" (jemon "6 v 6")
     */
    private function defaultPlayers(): string
    {
        return (string) $this->remember('home.default_players', fn () => trim((string) \App\Support\Tenancy::table('settings')
            ->where('key', 'default_players')
            ->value('value')));
    }

    /**
     * 👥 Players / Futsal size label.
     * - Kono location select na thakle: settings er default_players
     * - Location select korle: oi location er ground gulor players (alada alada hole " / " diye jora)
     * - Kichu na thakle fallback: default_players, tarpor shob ground er players
     */
    private function playersLabel($grounds, string $location): string
    {
        $default = $this->defaultPlayers();

        $collect = function ($list) {
            return $list
                ->pluck('players')
                ->map(fn ($p) => trim((string) $p))
                ->filter(fn ($p) => $p !== '')
                ->unique()
                ->values()
                ->all();
        };

        if ($location !== '') {
            $fromGrounds = $collect($grounds->filter(fn ($g) => trim((string) $g->location) === $location));
            if (! empty($fromGrounds)) {
                return implode(' / ', $fromGrounds);
            }
            return $default;
        }

        if ($default !== '') {
            return $default;
        }

        return implode(' / ', $collect($grounds));
    }

    /**
     * 💰 "Starting From" — shobcheye kom per-hour price (active slot theke).
     * - Location select korle shudhu oi location er ground er slot
     * - Slot na thakle null
     */
    private function startingPrice($grounds, string $location)
    {
        // ground_id (0 = ground chhara purono slot) => oi ground er shobcheye kom per-hour price
        $minByGround = $this->remember('home.min_prices.v1', function () {
            $out = [];
            $rows = \App\Support\Tenancy::table('recurring_slots')
                ->where('is_active', 1)
                ->get(['ground_id', 'start_time', 'end_time', 'price']);

            foreach ($rows as $r) {
                $minutes = $this->endMinutes($r->start_time, $r->end_time) - $this->toMinutes($r->start_time);
                if ($minutes <= 0) {
                    continue;
                }
                $perHour = ((float) $r->price) * 60 / $minutes;
                $key = (int) ($r->ground_id ?? 0);
                if (! isset($out[$key]) || $perHour < $out[$key]) {
                    $out[$key] = $perHour;
                }
            }
            return $out;
        });

        if ($location !== '') {
            $ids = $grounds->filter(fn ($g) => trim((string) $g->location) === $location)->pluck('id')->all();
        } else {
            $ids = array_merge([0], $grounds->pluck('id')->all());
        }

        $prices = [];
        foreach ($ids as $id) {
            if (isset($minByGround[(int) $id])) {
                $prices[] = $minByGround[(int) $id];
            }
        }

        if (empty($prices)) {
            return null;
        }

        $min = min($prices);
        return $min == floor($min) ? (int) $min : round($min, 2);
    }

    /**
     * Ekta nirdisto date er slot list banay.
     * - Sob active slot ashe (GROUND: shudhu active ground er slot)
     * - LOCATION: location dile shudhu oi location er ground er slot ashe
     * - Kono slot e booking thakle, SAME GROUND er SAME / OVERLAPPING time er slot booked dekhay
     * - 🔒 HOLD: kew slot e click kore booking korte thakle (hold), onno der kache "On hold" (is_held) dekhay
     * - ⏳ HOLD TIME: held_seconds = hold koto second pore shesh hobe (countdown er jonno)
     * - ⏳ HOLD TIME (absolute): held_until = hold shesh howar exact unix timestamp (server clock),
     *   frontend ei timestamp + serverTime diye countdown chalay, tai bar bar poll korte hoy na
     * - ❌ Booking chhara slot: start time chole gele list theke REMOVE
     * - ❌ Booked slot: tar end time chole gele (jemon 4-5pm hole 5pm er pore) list theke REMOVE
     * - ❌ Ager date hole kono slot-i ashe na
     * - booking_status (pending / confirmed)
     * - booked_by_name — customer name
     */
    private function buildSlotsForDate(string $date, string $location = '', ?string $holdToken = null, array $closedGroundIds = [], $closedHours = null): array
    {
        $now        = Carbon::now('Asia/Dhaka');
        $today      = $now->toDateString();
        $nowMin     = $this->nowMinutes($now);
        $isToday    = $date === $today;
        $isPastDate = $date < $today;

        // Ager date e kono slot dekhanor dorkar nai
        if ($isPastDate) {
            return [];
        }

        // 🔒 Onno der hold (nijer hold bad)
        $holds = app(SlotHoldService::class)->othersHolds($date, $holdToken);

        // ⚡ cache kora ground list theke id + map (extra query/join lage na)
        $grounds   = $this->activeGrounds();
        $groundMap = $grounds->keyBy('id');

        if ($location !== '') {
            $groundIds = $grounds->filter(fn ($g) => trim((string) $g->location) === $location)->pluck('id')->all();
            if (empty($groundIds)) {
                return [];
            }
        } else {
            $groundIds = $grounds->pluck('id')->all();
        }

        // 🔒 ei date e bondho ground gulo bad
        if ($closedGroundIds) {
            $groundIds = array_values(array_diff($groundIds, $closedGroundIds));
            if (empty($groundIds)) {
                return [];
            }
        }

        $slots = RecurringSlot::with('sport:id,name')
            // ⚡ shudhu dorkari column
            ->select(['id', 'sport_id', 'ground_id', 'start_time', 'end_time', 'price', 'is_active'])
            ->where('is_active', true)
            ->when(
                $location !== '',
                // LOCATION: shudhu oi location er ground
                fn ($q) => $q->whereIn('ground_id', $groundIds),
                // GROUND: inactive ground er slot public e dekhabe na (ground_id null hole purono slot, tai dekhabe)
                fn ($q) => $q->where(function ($w) use ($groundIds) {
                    $w->whereNull('ground_id')->orWhereIn('ground_id', $groundIds);
                })
            )
            ->orderBy('start_time')
            ->orderBy('id')
            ->get();

        // 🔒 Ei date er sob active booking (pending/confirmed) — MAATRO 1 ta query
        // ⚡ Ei date er booking list 3 second cache (hajar user ekshathe dhukleo DB te 1 bar-i query jabe).
        //    Booking hole/change hole Booking model nije ei cache muche dey. Final check booking er shomoy DB te-i hoy.
        $allBookings = Cache::remember(\App\Support\Tenancy::key('home.bookings.v1:' . $date), 3, function () use ($date) {
            return Booking::query()
                ->join('recurring_slots', 'recurring_slots.id', '=', 'bookings.recurring_slot_id')
                ->where('bookings.booking_date', $date)
                ->whereIn('bookings.status', ['pending', 'confirmed'])
                ->orderByDesc('bookings.id')
                ->get([
                    'bookings.recurring_slot_id',
                    'bookings.status',
                    'bookings.customer_name',
                    'recurring_slots.ground_id as slot_ground_id', // GROUND
                    'recurring_slots.start_time as slot_start',
                    'recurring_slots.end_time as slot_end',
                ])
                ->map(fn ($b) => [
                    'slot_id'   => (int) $b->recurring_slot_id,
                    'ground_id' => (int) $b->slot_ground_id, // GROUND
                    'start'     => $this->toMinutes($b->slot_start),
                    'end'       => $this->endMinutes($b->slot_start, $b->slot_end),
                    'status'    => $b->status,
                    'name'      => $b->customer_name,
                ])
                ->all();
        });

        // LOCATION dile shudhu oi location er ground er booking
        $bookings = $location !== ''
            ? array_values(array_filter($allBookings, fn ($b) => in_array($b['ground_id'], array_map('intval', $groundIds), true)))
            : $allBookings;

        $offers = Offer::forDate($date);

        return $slots
            ->map(function ($slot) use ($offers, $bookings, $isToday, $nowMin, $groundMap, $holds, $closedHours) {
                $slotStart = $this->toMinutes($slot->start_time);
                $slotEnd   = $this->endMinutes($slot->start_time, $slot->end_time);

                // 1) nijer slot-er booking age, 2) na thakle SAME GROUND er overlapping booking
                $activeBooking = null;
                foreach ($bookings as $b) {
                    if ($b['slot_id'] === (int) $slot->id) {
                        $activeBooking = $b;
                        break;
                    }
                }
                if (! $activeBooking) {
                    foreach ($bookings as $b) {
                        if (
                            $b['ground_id'] === (int) $slot->ground_id && // GROUND
                            $slotStart < $b['end'] && $slotEnd > $b['start']
                        ) {
                            $activeBooking = $b;
                            break;
                        }
                    }
                }

                $isBooked = (bool) $activeBooking;

                // ei somoy bondho (age theke booking thakle dekhay)
                if (! $isBooked && $closedHours?->contains(fn ($c) => $c->covers($slot->ground_id, $slot->start_time, $slot->end_time))) {
                    return null;
                }

                // 🔒 Onno keu ei slot (ba same ground er overlapping slot) hold kore rekhechhe kina
                // ⏳ Hold koto second pore shesh hobe (overlapping hold gulor moddhe sobcheye pore je shesh hobe)
                // ⏳ heldUntil = oi shesh howar absolute unix timestamp
                $isHeld      = false;
                $heldSeconds = 0;
                $heldUntil   = 0;
                if (! $isBooked) {
                    foreach ($holds as $h) {
                        if (
                            (int) $h['ground'] === (int) $slot->ground_id &&
                            $slotStart < (int) $h['end'] && $slotEnd > (int) $h['start']
                        ) {
                            $isHeld      = true;
                            $heldSeconds = max($heldSeconds, (int) ($h['expires'] ?? 0) - time());
                            $heldUntil   = max($heldUntil, (int) ($h['expires'] ?? 0));
                        }
                    }
                }

                // ❌ Shomoy chole gele REMOVE (shudhu ajker date e)
                if ($isToday) {
                    if ($isBooked) {
                        // Booked: tar end time porjonto thakbe, tarpor remove (4-5pm → 5pm e remove)
                        if ($slotEnd <= $nowMin) {
                            return null;
                        }
                    } elseif ($slotStart <= $nowMin) {
                        // Booked na: start time chole gele ar book kora jay na, tai remove
                        return null;
                    }
                }

                $ground = $slot->ground_id ? $groundMap->get($slot->ground_id) : null;
                $percent = Offer::percentFor($offers, $slot);

                return [
                    'id'             => $slot->id,
                    'start_time'     => substr((string) $slot->start_time, 0, 5),
                    'end_time'       => substr((string) $slot->end_time, 0, 5),
                    'price'          => Offer::apply((float) $slot->price, $percent),
                    'old_price'      => $percent ? (float) $slot->price : null,
                    'offer_percent'  => $percent ?: null,
                    'is_booked'      => $isBooked,
                    // 🔒 onno keu booking korche (hold) — click kora jabe na
                    'is_held'        => $isHeld,
                    // ⏳ hold koto second pore shesh hobe (purono / fallback)
                    'held_seconds'   => $isHeld ? max(0, $heldSeconds) : 0,
                    // ⏳ hold shesh howar absolute unix timestamp (server clock) — countdown er jonno
                    'held_until'     => $isHeld ? $heldUntil : null,
                    // Past slot ekhon list e thake-i na, tai sobshomoy false
                    'is_past'        => false,
                    'available'      => ! $isBooked && ! $isHeld,

                    // Backend-driven status + customer name
                    'booking_status' => $isBooked ? $activeBooking['status'] : null,   // pending | confirmed
                    'booked_by_name' => $isBooked ? $activeBooking['name'] : null,

                    // onno slot er booking er karone block hole true
                    'blocked_by_other_sport' => $isBooked && $activeBooking['slot_id'] !== (int) $slot->id,

                    'sport_id'       => $slot->sport_id,
                    'sport_name'     => $slot->sport?->name,

                    // GROUND + LOCATION
                    'ground_id'       => $slot->ground_id,
                    'ground_name'     => $ground?->name,
                    'ground_location' => $ground?->location,
                ];
            })
            ->filter()   // remove kora (null) slot bad
            ->values()
            ->all();
    }

    private function countAvailable(array $slots): int
    {
        $count = 0;
        foreach ($slots as $s) {
            if (! empty($s['available'])) {
                $count++;
            }
        }
        return $count;
    }

    /**
     * Ground-wise closed date: [shob bondho kina, bondho ground id list].
     * Selected location er shob ground bondho hole 'closed' = true.
     */
    private function closedState(string $date, $grounds, string $location): array
    {
        // ⚡ ekta-i query: date er shob closure (reason shoho)
        $all = ClosedDate::whereDate('closed_date', $date)->orderBy('start_time')->get(['ground_id', 'reason', 'start_time', 'end_time']);
        [$rows, $partial] = $all->partition(fn ($r) => $r->start_time === null);

        // shudhu kichu somoy bondho: site e note dekhanor jonno + slot bad dewar jonno
        $names = $grounds->keyBy('id');
        $inScope = $partial->filter(fn ($r) => $r->ground_id === null || $location === ''
            || trim((string) $names->get($r->ground_id)?->location) === $location);
        $hours = $inScope->map(fn ($r) => [
            'name'   => $r->ground_id ? ($names->get($r->ground_id)?->name ?? '') : 'All grounds',
            'time'   => $r->hoursLabel(),
            'reason' => trim((string) $r->reason),
        ])->filter(fn ($h) => $h['name'] !== '')->values()->all();
        $extra = ['hours' => $hours, 'partial' => $partial->values()];

        if ($rows->isEmpty()) {
            return [false, [], ['reason' => '', 'courts' => []] + $extra];
        }

        $allRow = $rows->first(fn ($r) => $r->ground_id === null);
        if ($allRow) {
            return [true, [], ['reason' => trim((string) $allRow->reason), 'courts' => []] + $extra];
        }

        $scopeGrounds = $location !== ''
            ? $grounds->filter(fn ($g) => trim((string) $g->location) === $location)
            : $grounds;
        $byId = $scopeGrounds->keyBy('id');

        $courts = [];
        $ids    = [];
        foreach ($rows as $r) {
            $gid   = (int) $r->ground_id;
            $ids[] = $gid;
            if ($g = $byId->get($gid)) {
                $courts[$gid] = [
                    'id'       => $gid,
                    'name'     => $g->name,
                    'location' => trim((string) $g->location),
                    'reason'   => trim((string) $r->reason),
                ];
            }
        }
        $ids = array_values(array_unique($ids));

        $scope     = $scopeGrounds->pluck('id')->map(fn ($i) => (int) $i)->all();
        $allClosed = $scope && ! array_diff($scope, $ids);

        return [$allClosed, $ids, ['reason' => '', 'courts' => array_values($courts)] + $extra];
    }

    /** Home page er offer banner: ajke ba samne cholbe emon offer (location onujayi) */
    private function offerList($grounds, string $location): array
    {
        // plan e offer na thakle discount lage na, tai banner o na
        if (! \App\Support\Tenancy::can('offers')) {
            return [];
        }
        $today = Carbon::now('Asia/Dhaka')->toDateString();
        $scope = $location !== ''
            ? $grounds->filter(fn ($g) => trim((string) $g->location) === $location)
            : $grounds;
        $names = $scope->pluck('name', 'id');

        return Offer::where('is_active', true)
            ->whereDate('end_date', '>=', $today)
            ->where(fn ($q) => $q->whereNull('ground_id')->orWhereIn('ground_id', $names->keys()))
            ->orderBy('start_date')->orderByDesc('percent')->limit(6)->get()
            ->map(fn (Offer $o) => [
                'id'      => $o->id,
                'title'   => $o->title,
                'percent' => $o->percent,
                'ground'  => $o->ground_id ? $names[$o->ground_id] : 'All grounds',
                'dates'   => $o->dateLabel(),
                'hours'   => $o->timeLabel(),
                'go'      => max($today, $o->start_date->toDateString()),
            ])->all();
    }

    /** Browser e page sotti khulle ekbar ashe (POST /visit) */
    public function visit(Request $request, \App\Services\VisitorCounter $visitors)
    {
        $visitors->record($request);

        return response()->noContent();
    }

    /**
     * Home page
     */
    /** Payment shesh na kora booking er slot chhere dey, response pathanor pore (page slow hoy na) */
    private function expirePayments(): void
    {
        dispatch(fn () => app(\App\Services\OnlinePaymentService::class)->expireOld())->afterResponse();
    }

    public function index(Request $request)
    {
        $this->expirePayments();

        $visitors = app(\App\Services\VisitorCounter::class);

        $now   = Carbon::now('Asia/Dhaka');
        $today = $now->toDateString();

        $date = $request->query('date', $today);
        try {
            $date = Carbon::createFromFormat('Y-m-d', $date, 'Asia/Dhaka')->toDateString();
        } catch (\Throwable $e) {
            $date = $today;
        }

        // LOCATION: backend theke location list + selected location
        $grounds   = $this->activeGrounds();
        $locations = $this->locationList($grounds);
        $location  = $this->resolveLocation($request->query('location', ''), $locations);

        [$closed, $closedIds, $closedInfo] = $this->closedState($date, $grounds, $location);

        // ⚡ ekbar-i build, closed hole build-i kori na
        $slots          = $closed ? [] : $this->buildSlotsForDate($date, $location, $this->holdToken($request), $closedIds, $closedInfo['partial']);
        $availableCount = $closed ? 0 : $this->countAvailable($slots);

        return Inertia::render('Welcome', [
            'today'          => $now->format('D, M d, Y'),
            'selectedDate'   => $date,
            'closed'         => $closed,
            'closedReason'   => $closedInfo['reason'],
            'closures'       => $closedInfo['courts'],
            'closedHours'    => $closedInfo['hours'],
            'slots'          => $slots,
            'availableCount' => $availableCount,
            'offers'         => $this->offerList($grounds, $location),

            // LOCATION
            'locations'        => $locations,
            'selectedLocation' => $location,

            // 👥 Players / Futsal size (location select korle oi ground er) + 💰 Starting From price
            'advance'        => \App\Services\AdvancePayment::rule(),
            'gateways'       => \App\Models\PaymentGateway::active(),
            'playersLabel'   => $this->playersLabel($grounds, $location),
            'startingPrice'  => $this->startingPrice($grounds, $location),

            // server er shomoy — frontend e shomoy chole gele slot remove korar jonno
            'serverToday'    => $today,
            'nowMinutes'     => $this->nowMinutes($now),
            // ⏳ server er unix time — hold countdown er (held_until) sathe milanor jonno
            'serverTime'     => time(),

            // ⚡ gallery te limit + cache (page halka hoy)
            'galleryImages'  => $this->remember('home.gallery', fn () => \App\Support\Tenancy::can('gallery') ? Gallery::latest()->limit(30)->get() : collect()),
            // ✅ booking drawer er optional category list (manage_sports table theke)
            'sports'         => $this->remember('home.sports', fn () => \App\Support\Tenancy::table('manage_sports')
                                    ->where('is_active', 1)
                                    ->orderBy('name')
                                    ->get(['id', 'name'])),
            // GROUND: active ground list (sort order onujayi) + location + players
            'grounds'        => $grounds,

            // 👥 footer er visitor counter (30s cache)
            'countVisit'     => $visitors->needed($request),   // browser page khule tobei /visit e janabe
            'visitorStats'   => fn () => $visitors->stats(),

            // 🌙 Raat 12 ta – bhor 6 ta er slot ache kina (next-day note dekhanor jonno)
            'hasLateSlots'   => $this->remember('home.late.v1', fn () => \App\Models\RecurringSlot::where('is_active', true)
                                    ->where('start_time', '<', '06:00:00')->exists()),
        ]);
    }

    /**
     * AJAX endpoint — date / location change korle ekhane theke slot ashe
     */
    public function slots(Request $request)
    {
        $this->expirePayments();

        $request->validate([
            'date'     => 'required|date_format:Y-m-d',
            'location' => 'nullable|string|max:255',
        ]);

        $now    = Carbon::now('Asia/Dhaka');
        $date   = $request->query('date');

        $grounds   = $this->activeGrounds();
        $locations = $this->locationList($grounds);
        $location  = $this->resolveLocation($request->query('location', ''), $locations);

        [$closed, $closedIds, $closedInfo] = $this->closedState($date, $grounds, $location);

        $slots          = $closed ? [] : $this->buildSlotsForDate($date, $location, $this->holdToken($request), $closedIds, $closedInfo['partial']);
        $availableCount = $closed ? 0 : $this->countAvailable($slots);

        return response()->json([
            'date'           => $date,
            'closed'         => $closed,
            'closedReason'   => $closedInfo['reason'],
            'closures'       => $closedInfo['courts'],
            'closedHours'    => $closedInfo['hours'],
            'slots'          => $slots,
            'availableCount' => $availableCount,
            'location'       => $location,
            'playersLabel'   => $this->playersLabel($grounds, $location),
            'startingPrice'  => $this->startingPrice($grounds, $location),
            'label'          => Carbon::createFromFormat('Y-m-d', $date, 'Asia/Dhaka')->format('D, M d, Y'),
            'serverToday'    => $now->toDateString(),
            'nowMinutes'     => $this->nowMinutes($now),
            // ⏳ server er unix time — hold countdown er (held_until) sathe milanor jonno
            'serverTime'     => time(),
        ]);
    }

    /**
     * 🔒 Book e click korle slot hold kore (onno keu ar click korte parbe na).
     * Drawer khola thakle frontend 30 second por por ekhane abar hit kore hold renew kore.
     */
    public function holdSlots(Request $request)
    {
        $data = $request->validate([
            'date'       => 'required|date_format:Y-m-d',
            'token'      => 'required|string|min:8|max:100',
            'slot_ids'   => 'required|array|min:1|max:48',
            'slot_ids.*' => 'integer',
        ]);

        $result = app(SlotHoldService::class)->hold($data['date'], $data['token'], $data['slot_ids']);

        return response()->json($result, $result['ok'] ? 200 : 409);
    }

    /**
     * 🔓 Drawer bondho / tab bondho hole hold release — slot abar available.
     */
    public function releaseSlots(Request $request)
    {
        $data = $request->validate([
            'date'  => 'required|date_format:Y-m-d',
            'token' => 'required|string|min:8|max:100',
        ]);

        app(SlotHoldService::class)->release($data['date'], $data['token']);

        return response()->json(['ok' => true]);
    }
}