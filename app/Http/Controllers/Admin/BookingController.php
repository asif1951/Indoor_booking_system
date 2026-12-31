<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\ClosedDate;
use App\Models\Customer;
use App\Models\Offer;
use App\Models\Ground;
use App\Models\ManageSports;
use App\Models\RecurringSlot;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class BookingController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', 'all');

        // ✅ Ground filter (grounds table theke)
        $grounds  = Ground::orderBy('name')->get(['id', 'name']);
        $groundId = (string) $request->query('ground', 'all');
        if ($groundId !== 'all' && ! $grounds->contains('id', (int) $groundId)) {
            $groundId = 'all';
        }

        $base = Booking::query()->when($groundId !== 'all', fn ($q) => $q->where('ground_id', (int) $groundId));
        $this->applySearch($base, $search);

        // Ek booking = ek card (multi-hour holeo), tai shob count group hishebe, ek query te
        $perStatus = fn (string $s) => 'COUNT(DISTINCT CASE WHEN status = \'' . $s . '\' THEN ' . Booking::GROUP_SQL . ' END)';
        $c = (clone $base)->selectRaw('COUNT(DISTINCT ' . Booking::GROUP_SQL . ') AS total, '
            . "{$perStatus('pending')} AS pending, {$perStatus('confirmed')} AS confirmed, {$perStatus('cancelled')} AS cancelled")->toBase()->first();
        $counts = [
            'all'       => (int) $c->total,
            'pending'   => (int) $c->pending,
            'confirmed' => (int) $c->confirmed,
            'cancelled' => (int) $c->cancelled,
        ];

        // ✅ Sport-wise booking counts
        $sportRows = (clone $base)
            ->whereNotNull('sport_id')
            ->selectRaw('sport_id, COUNT(DISTINCT ' . Booking::GROUP_SQL . ') AS total, '
                . "{$perStatus('pending')} AS pending, {$perStatus('confirmed')} AS confirmed")
            ->groupBy('sport_id')
            ->toBase()->get();
        $sportNames  = $sportRows->isEmpty() ? collect() : ManageSports::whereIn('id', $sportRows->pluck('sport_id'))->pluck('name', 'id');
        $sportCounts = $sportRows
            ->map(fn ($row) => [
                'sport_id'  => (int) $row->sport_id,
                'name'      => $sportNames[$row->sport_id] ?? 'Unknown',
                'total'     => (int) $row->total,
                'pending'   => (int) $row->pending,
                'confirmed' => (int) $row->confirmed,
            ])
            ->sortByDesc('total')
            ->values()
            ->toArray();

        // Group hishebe paginate (DB te), tai protita page e thik 20 ta card; tarpor shudhu oi page er row ana
        $byStatus = in_array($status, ['pending', 'confirmed', 'cancelled'], true);
        $bookings = (clone $base)
            ->when($byStatus, fn ($q) => $q->where('status', $status))
            ->selectRaw(Booking::GROUP_SQL . ' AS gk, MAX(id) AS last_id, MAX(booking_date) AS bdate')
            ->groupBy('gk')
            ->orderByDesc('bdate')
            ->orderByDesc('last_id')
            ->paginate(20, ['*'], 'page', null, $counts[$byStatus ? $status : 'all'])
            ->withQueryString();

        $rows = Booking::with(['slot.sport:id,name', 'sport:id,name', 'ground:id,name'])
            ->whereIn('id', $bookings->getCollection()->pluck('last_id'))->get()->keyBy('id');
        $bookings->setCollection($bookings->getCollection()->map(fn ($g) => $rows[(int) $g->last_id] ?? null)->filter()->values());

        // ✅ Multi-hour booking er card e pura range / total dam boshano (1AM–3AM)
        $this->mergeGroupedBookings($bookings);

        $summary = [
            'pending_count' => Booking::where('status', 'pending')->count(),
            'latest_id'     => (int) (Booking::max('id') ?? 0),
            'recent_ids'    => Booking::orderByDesc('id')->limit(200)->pluck('id')->all(),
        ];

        return Inertia::render('Admin/Bookings/Index', [
            'bookings'    => $bookings,
            'filters'     => [
                'search' => $search,
                'status' => $status,
                'ground' => $groundId,
            ],
            'grounds'     => $grounds,
            'counts'      => $counts,
            'sportCounts' => $sportCounts,
            'summary'     => $summary,
        ]);
    }

    private function applySearch($query, string $search): void
    {
        if ($search === '') {
            return;
        }

        $like   = '%' . $search . '%';
        $prefix = $search . '%';

        $query->where(function ($q) use ($like, $prefix) {
            $q->where('customer_name', 'like', $like)
              ->orWhere('customer_phone', 'like', $like)
              ->orWhere('booking_code', 'like', $like)
              ->orWhere('transaction_id', 'like', $prefix)
              ->orWhereHas('slot.sport', function ($c) use ($like) {
                  $c->where('name', 'like', $like);
              })
              ->orWhereHas('ground', function ($c) use ($like) {
                  $c->where('name', 'like', $like);
              });
        });
    }

    // =====================================================================
    //  Multi-hour booking group helpers
    //  Ekta multi-hour booking e prottek ghontar jonno alada row toiri hoy
    //  (same name, phone, date, payment method, transaction id). Ekhane
    //  oigulo ke ek group dhore ek card e dekhano hoy.
    // =====================================================================

    private function groupKey(Booking $b): string
    {
        // chhoto / boro hater okkhor DB te ek dhora hoy, tai ekhaneo
        return mb_strtolower(implode('|', [
            (string) $b->customer_phone,
            Carbon::parse($b->booking_date)->toDateString(),
            (string) $b->payment_method,
            (string) $b->transaction_id,
        ]));
    }

    /**
     * Ekta booking er shob sibling (nijer soho) — transaction_id na thakle sudhu nijei.
     */
    private function groupSiblings(Booking $booking)
    {
        if (! $booking->transaction_id) {
            return collect([$booking]);
        }

        $siblings = Booking::where('transaction_id', $booking->transaction_id)
            ->where('customer_phone', $booking->customer_phone)
            ->where('payment_method', $booking->payment_method)
            ->whereDate('booking_date', Carbon::parse($booking->booking_date)->toDateString())
            ->get();

        return $siblings->isEmpty() ? collect([$booking]) : $siblings;
    }

    /**
     * Paginated list er prottek card e (group er sobcheye boro id) pura range / total price /
     * koyta slot ta attach kore.
     */
    private function mergeGroupedBookings($paginator): void
    {
        $items = $paginator->getCollection();
        if ($items->isEmpty()) {
            return;
        }

        $trxIds = $items->pluck('transaction_id')->filter()->unique()->values()->all();

        $siblings = $trxIds
            ? Booking::with('slot')->whereIn('transaction_id', $trxIds)->get()
            : collect();

        $groups = $siblings->groupBy(fn ($b) => $this->groupKey($b));

        $result = $items
            ->map(function ($b) use ($groups) {
                if (! $b->transaction_id) {
                    return $b;
                }

                $g = $groups->get($this->groupKey($b));
                if (! $g || $g->count() < 2) {
                    return $b;
                }

                $sorted = $g->filter(fn ($x) => $x->slot)
                    ->sortBy(fn ($x) => $this->bsToMinutes($x->slot->start_time))
                    ->values();

                if ($sorted->isEmpty()) {
                    return $b;
                }

                $first = $sorted->first()->slot;
                $last  = $sorted->last()->slot;

                $start = $this->bsToMinutes($first->start_time);
                $end   = $this->bsEndMinutes($last->start_time, $last->end_time);

                $b->setAttribute('range_start', $first->start_time);
                $b->setAttribute('range_end', $last->end_time);
                $b->setAttribute('group_price', (float) $g->sum(fn ($x) => (float) $x->price));
                $b->setAttribute('group_paid', (float) $g->sum(fn ($x) => (float) $x->paid_amount));
                $b->setAttribute('slot_count', $sorted->count());
                $b->setAttribute('total_minutes', max(0, $end - $start));
                $b->setAttribute('group_ids', $g->pluck('id')->values()->all());

                return $b;
            })
            ->values();

        $paginator->setCollection($result);
    }

    public function markSeen(Request $request)
    {
        $data = $request->validate([
            'latest_id' => ['required', 'integer', 'min:0'],
        ]);

        $key     = $this->seenCacheKey($request);
        $current = (int) Cache::get(\App\Support\Tenancy::key($key), 0);

        Cache::forever(\App\Support\Tenancy::key($key), max($current, (int) $data['latest_id']));

        return back();
    }

    private function seenCacheKey(Request $request): string
    {
        return 'admin_last_seen_booking_id_' . ($request->user()?->id ?? 'guest');
    }

    /**
     * ✅ FIXED — Public site (Welcome.vue) er POST /booking/quick ekhane ashe.
     * Ekhon ek ba ekadhik CONTINUOUS slot (slot_ids[]) ekshathe book kora jay.
     * Prottek slot er jonno ekta kore booking row toiri hoy, price DB theke ashe.
     * ✅ Overlap check shudhu SAME ground er slot er moddhe hoy.
     * ✅ Je slot er shomoy chole gese (ajker date e) segulo ar book kora jabe na.
     */
    public function store(Request $request)
    {
        // online payment (OnlinePaymentController) server theke set kore; customer pathate pare na
        $gateway = $request->attributes->get('gateway');

        $data = $request->validate([
            'slot_id'        => ['required', 'integer', 'exists:recurring_slots,id'],
            'slot_ids'       => ['nullable', 'array', 'max:48'],
            'slot_ids.*'     => ['integer', 'exists:recurring_slots,id'],
            'sport_id'       => ['nullable', 'integer', 'exists:manage_sports,id'],
            'date'           => ['required', 'date_format:Y-m-d'],
            'name'           => ['required', 'string', 'max:100'],
            'phone'          => ['required', 'regex:/^01[3-9]\d{8}$/'],
            'payment_method' => ['required', 'in:bkash,nagad'],
            'transaction_id' => [$gateway ? 'nullable' : 'required', 'string', 'min:6', 'max:50'],
            'amount'         => ['required', 'numeric', 'min:0'],
            'screenshot'     => ['nullable', 'image', 'max:10240'],
        ]);

        $slotIds = collect($data['slot_ids'] ?? [])
            ->push($data['slot_id'])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if (! $gateway && in_array($data['payment_method'], \App\Models\PaymentGateway::active(), true)) {
            throw ValidationException::withMessages(['payment_method' => 'Please pay with the online payment button.']);
        }

        $voucherCode = null;
        $pushInfo    = null;
        $madeIds     = [];
        $payNow      = 0.0;

        // Screenshot compress DB lock er BAIRE (boro chobi hole lock ber somoy atke thakbe na)
        $screenshotPath = null;
        if ($request->hasFile('screenshot')) {
            $screenshotPath = \App\Services\ImageStore::store($request->file('screenshot'), 'booking-screenshots', 1280, 250);
        }

        try {
        DB::transaction(function () use ($data, $request, $slotIds, $screenshotPath, $gateway, &$voucherCode, &$pushInfo, &$madeIds, &$payNow) {
            // 🔒 Selected slot gulo + tader same ground er overlapping slot lock
            $all      = RecurringSlot::get(['id', 'ground_id', 'start_time', 'end_time']);
            $selected = $all->whereIn('id', $slotIds);

            $overlapIds = [];
            foreach ($all as $other) {
                $os = $this->bsToMinutes($other->start_time);
                $oe = $this->bsEndMinutes($other->start_time, $other->end_time);

                foreach ($selected as $s) {
                    // ✅ onno ground er slot ignore
                    if ((int) $other->ground_id !== (int) $s->ground_id) {
                        continue;
                    }

                    $ss = $this->bsToMinutes($s->start_time);
                    $se = $this->bsEndMinutes($s->start_time, $s->end_time);

                    if ($os < $se && $oe > $ss) {
                        $overlapIds[] = (int) $other->id;
                        break;
                    }
                }
            }
            foreach ($slotIds as $id) {
                $overlapIds[] = (int) $id;
            }
            $overlapIds = array_values(array_unique($overlapIds));
            sort($overlapIds);

            $locked = RecurringSlot::whereIn('id', $overlapIds)->orderBy('id')->lockForUpdate()->get();

            $this->assertGroundsActive($slotIds);

            $slots = $locked
                ->whereIn('id', $slotIds)
                ->sortBy(fn ($s) => $this->bsToMinutes($s->start_time))
                ->values();

            if ($slots->count() !== count($slotIds)) {
                throw ValidationException::withMessages([
                    'slot_ids' => 'নির্বাচিত slot পাওয়া যায়নি।',
                ]);
            }

            // ✅ Shob slot ek ground er hote hobe
            if ($slots->pluck('ground_id')->map(fn ($g) => (int) $g)->unique()->count() > 1) {
                throw ValidationException::withMessages([
                    'slot_ids' => 'একসাথে শুধু একটি ground-এর slot বুক করা যাবে।',
                ]);
            }

            // 1) Prottek slot active kina
            foreach ($slots as $slot) {
                if (! $slot->is_active) {
                    throw ValidationException::withMessages([
                        'slot_id' => 'এই slot এখন booking-এর জন্য চালু নেই।',
                    ]);
                }
            }

            // 1.5) ❌ Shomoy chole gese emon slot book kora jabe na
            if ($this->anySlotPassed($slots, $data['date'])) {
                throw ValidationException::withMessages([
                    'slot_id' => 'এই slot-এর সময় পার হয়ে গেছে। অনুগ্রহ করে অন্য সময় বেছে নিন।',
                ]);
            }

            // 2) Slot gulo continuous kina
            for ($i = 1; $i < $slots->count(); $i++) {
                $prev = $slots[$i - 1];
                $cur  = $slots[$i];

                if ($this->bsEndMinutes($prev->start_time, $prev->end_time) !== $this->bsToMinutes($cur->start_time)) {
                    throw ValidationException::withMessages([
                        'slot_ids' => 'নির্বাচিত slot গুলো একটানা (continuous) হতে হবে।',
                    ]);
                }
            }

            // 3) Closed date kina
            if (ClosedDate::isClosedFor($data['date'], $slots->first()->ground_id, $slots)) {
                throw ValidationException::withMessages([
                    'date' => 'এই তারিখে booking বন্ধ।',
                ]);
            }

            // 4) Already booked kina (nijer slot + SAME ground er overlapping slot)
            $alreadyBooked = Booking::whereIn('recurring_slot_id', $overlapIds)
                ->where('booking_date', $data['date'])
                ->whereIn('status', ['pending', 'confirmed'])
                ->lockForUpdate()
                ->exists();

            if ($alreadyBooked) {
                throw ValidationException::withMessages([
                    'slot_id' => 'এই slot ইতিমধ্যে booking করা হয়েছে।',
                ]);
            }

            // 5) Screenshot ager-i compress hoye geche, shob row te same path

            // 5.5) 💰 Advance payment: backend rule onujayi minimum koto dite hobe (customer beshi / pura dite pare)
            $offers   = Offer::forDate($data['date']);
            $list     = $slots->map(fn ($s) => (float) $s->price)->values()->all();
            $prices   = $slots->values()->map(fn ($s) => Offer::apply((float) $s->price, Offer::percentFor($offers, $s)))->all();
            $total    = array_sum($prices);
            $minutes  = $slots->sum(fn ($s) => $this->bsEndMinutes($s->start_time, $s->end_time) - $this->bsToMinutes($s->start_time));
            $required = \App\Services\AdvancePayment::required($total, null, $minutes / 60);
            $paying   = min((float) $data['amount'], $total);
            if ($paying + 0.001 < $required) {
                throw ValidationException::withMessages([
                    'amount' => 'Minimum advance payment is ৳' . rtrim(rtrim(number_format($required, 2, '.', ''), '0'), '.') . '.',
                ]);
            }
            $paidSplit = \App\Services\AdvancePayment::split($gateway ? 0 : $paying, $prices);
            $payNow = $paying;

            // 6) Prottek slot er jonno ekta booking row (pending)
            foreach ($slots->values() as $idx => $slot) {
                do {
                    $code = 'BK-' . strtoupper(Str::random(10));
                } while (Booking::where('booking_code', $code)->exists());

                $madeIds[] = Booking::create([
                    'ground_id'         => $slot->ground_id,
                    'customer_name'     => $data['name'],
                    'customer_phone'    => $data['phone'],
                    'recurring_slot_id' => $slot->id,
                    'sport_id'          => $data['sport_id'] ?? $slot->sport_id,
                    'booking_date'      => $data['date'],
                    'price'             => $prices[$idx], // 🔒 price DB theke (offer thakle komano)
                    'discount_amount'   => $list[$idx] - $prices[$idx],
                    'paid_amount'       => $paidSplit[$idx] ?? 0,
                    'booking_code'      => $code,
                    'status'            => 'pending',
                    'payment_method'    => $data['payment_method'],
                    'transaction_id'    => $gateway ? null : $data['transaction_id'],
                    'screenshot_path'   => $screenshotPath,
                ])->id;

                // 🧾 prothom booking er code — voucher page ei code diye sob slot (group) dekhabe
                $voucherCode ??= $code;
            }

            // 🔔 admin ke push notification pathanor tothyo (customer er naam/phone na)
            $pushInfo = [
                'ground_id' => $slots->first()->ground_id,
                'date'      => $data['date'],
                'start'     => (string) $slots->first()->start_time,
                'end'       => (string) $slots->last()->end_time,
                'count'     => $slots->count(),
                'code'      => (string) $voucherCode,
            ];
        });
        } catch (\Throwable $e) {
            // booking hoy ni (slot nea / validation) — upload kora chobi ar rakhbo na
            \App\Services\ImageStore::delete($screenshotPath);
            throw $e;
        }

        if ($gateway) {
            // taka verify hoyar por confirm + notification (OnlinePaymentService)
            $request->attributes->set('gateway_booking', ['ids' => $madeIds, 'amount' => $payNow, 'code' => $voucherCode]);

            return back();
        }

        // 🔔 Response pathanor PORE notification jabe — booking er speed e kono prabhab nai
        if ($pushInfo) {
            dispatch(fn () => app(\App\Services\BookingPushService::class)->newBooking($pushInfo))->afterResponse();
        }

        return back()
            ->with('success', 'Booking submitted successfully! Please wait for admin confirmation.')
            ->with('voucher_code', $voucherCode);
    }

    public function updateStatus(Request $request, Booking $booking)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['pending', 'confirmed', 'cancelled'])],
        ]);

        // ✅ Multi-hour booking hole group er shob row ek sathe update hobe
        $group    = $this->groupSiblings($booking);
        $groupIds = $group->pluck('id')->all();

        if ($data['status'] !== 'cancelled' && $this->overlapsOtherBooking($group, $groupIds)) {
            return back()->withErrors([
                'status' => 'এই তারিখের slot ইতিমধ্যে অন্য booking-এর জন্য ব্যবহৃত।',
            ]);
        }

        $wasConfirmed = $group->every(fn ($b) => $b->status === 'confirmed');

        Booking::whereIn('id', $groupIds)->update(['status' => $data['status']]);
        if ($data['status'] === 'confirmed') {
            Customer::remember($group);
        }

        // 📩 Pending -> Confirmed hole customer ke SMS (response er pore, tai admin ke wait korte hoy na)
        if ($data['status'] === 'confirmed' && ! $wasConfirmed) {
            dispatch(fn () => \App\Services\SmsService::bookingConfirmed($groupIds))->afterResponse();
        }

        return back()->with('success', 'Booking status update হয়েছে।');
    }

    /** Same ground e same / overlapping somoye onno kono pending ba confirmed booking ache kina */
    private function overlapsOtherBooking($group, array $groupIds): bool
    {
        $group = \Illuminate\Database\Eloquent\Collection::make($group)->load('slot:id,ground_id,start_time,end_time');

        foreach ($group->groupBy(fn ($b) => $b->booking_date->toDateString()) as $date => $mine) {
            $others = Booking::with('slot:id,ground_id,start_time,end_time')
                ->whereDate('booking_date', $date)
                ->whereIn('status', ['pending', 'confirmed'])
                ->whereNotIn('id', $groupIds)
                ->get();

            foreach ($mine as $item) {
                if (! $item->slot) {
                    continue;
                }
                [$s, $e] = ClosedDate::range($item->slot->start_time, $item->slot->end_time);

                $hit = $others->contains(function ($o) use ($item, $s, $e) {
                    if ($o->recurring_slot_id === $item->recurring_slot_id) {
                        return true;
                    }
                    if (! $o->slot || (int) $o->slot->ground_id !== (int) $item->slot->ground_id) {
                        return false;
                    }
                    [$os, $oe] = ClosedDate::range($o->slot->start_time, $o->slot->end_time);

                    return $os < $e && $oe > $s;
                });

                if ($hit) {
                    return true;
                }
            }
        }

        return false;
    }

    // =====================================================================
    //  ADMIN "BOOK SLOT" PAGE (walk-in / phone customer)
    //  GET  /admin/book-slot  → create()       (admin.book-slot.create)
    //  POST /admin/book-slot  → storeManual()  (admin.book-slot.store)
    // =====================================================================

    public function create(Request $request)
    {
        $now   = Carbon::now('Asia/Dhaka');
        $today = $now->toDateString();

        $date = $request->query('date', $today);
        try {
            $date = Carbon::createFromFormat('Y-m-d', $date, 'Asia/Dhaka')->toDateString();
        } catch (\Throwable $e) {
            $date = $today;
        }
        // ager date shudhu admin dekhte / book korte parbe
        if ($date < $today && ! $this->canBackdate()) {
            $date = $today;
        }

        $closedG = ClosedDate::closedGrounds($date);
        $closed  = $closedG['all'];

        $sports = ManageSports::where('is_active', true)->orderBy('name')->get(['id', 'name']);

        // ✅ Ground list (slot gulo ground onujayi dekhanor jonno)
        $grounds = Ground::where('is_active', true)->orderBy('name')->get(['id', 'name']);

        // ✅ Backend filter — status (all / available / booked) + sport + ground
        $status = (string) $request->query('status', 'all');
        if (! in_array($status, ['all', 'available', 'booked'], true)) {
            $status = 'all';
        }

        $sport = (string) $request->query('sport', 'all');
        if ($sport !== 'all' && ! $sports->contains('id', (int) $sport)) {
            $sport = 'all';
        }

        $ground = (string) $request->query('ground', 'all');
        if ($ground !== 'all' && ! $grounds->contains('id', (int) $ground)) {
            $ground = 'all';
        }

        // ✅ Ekbar-i shob ground er slot ana (ground pill er count ground filter er upor nirbhor kore na)
        $holdToken = trim((string) $request->header('X-Hold-Token', ''));
        $holdToken = $holdToken !== '' ? substr($holdToken, 0, 100) : null;

        $full = collect($closed ? [] : $this->bookSlotList($date, null, $holdToken))
            ->reject(fn ($s) => $closedG['ids'] && in_array((int) ($s['ground_id'] ?? 0), $closedG['ids'], true))
            ->values();

        // kichu somoy bondho: booking nai emon slot gulo bad
        $partial = ClosedDate::partial($date);
        $full = $full->reject(fn ($s) => ! $s['booked']
            && $partial->contains(fn ($c) => $c->covers($s['ground_id'] ?? null, $s['start_time'], $s['end_time'])))->values();

        $groundTotals = ['all' => $full->count()];
        foreach ($grounds as $g) {
            $groundTotals[$g->id] = $full->where('ground_id', $g->id)->count();
        }

        $all = $ground !== 'all' ? $full->where('ground_id', (int) $ground)->values() : $full;

        // Sport chip er count — slot e sport_id thakle-i sport pill dekhabe (slot gulo ground er, tai prai khali)
        $sportTotals = ['all' => $all->count()];
        foreach ($sports as $s) {
            $sportTotals[$s->id] = $all->where('sport_id', $s->id)->count();
        }
        $sportsWithSlots = $sports->filter(fn ($s) => $full->where('sport_id', $s->id)->isNotEmpty())->values();

        // Selected sport er slot (status filter er age) — count ekhan theke
        $scoped = $sport === 'all' ? $all : $all->where('sport_id', (int) $sport);

        $counts = [
            'total'     => $scoped->count(),
            'available' => $scoped->where('booked', false)->where('is_held', false)->count(),
            'held'      => $scoped->where('is_held', true)->count(),
            'booked'    => $scoped->where('booked', true)->count(),
            'pending'   => $scoped->where('booked', true)->where('booking_status', 'pending')->count(),
        ];

        $slots = match ($status) {
            'available' => $scoped->where('booked', false)->where('is_held', false),
            'booked'    => $scoped->where('booked', true),
            default     => $scoped,
        };

        return Inertia::render('Admin/BookSlot/Index', [
            'today'       => $today,
            'canBackdate' => $this->canBackdate(),
            'canFree'     => $request->user()->role === 'admin',
            'advance'     => \App\Services\AdvancePayment::rule(),
            'date'        => $date,
            'closed'      => $closed,
            'closedHours' => $partial->load('ground:id,name')->map(fn ($c) => ($c->ground->name ?? 'All grounds') . ': ' . $c->hoursLabel() . ($c->reason ? ' (' . $c->reason . ')' : ''))->values(),
            'slots'       => $slots->values()->all(),
            'counts'      => $counts,
            'sportTotals' => $sportTotals,
            'serverTime'  => time(),
            'groundTotals' => $groundTotals,
            'filters'     => ['status' => $status, 'sport' => $sport, 'ground' => $ground],
            'sports'      => $sportsWithSlots,
            'grounds'     => $grounds,
        ]);
    }

    /**
     * Admin theke booking = sorasori 'confirmed'.
     * ✅ Shudhu selected ground e booking hoy. Onno ground er same time er slot block hoy na.
     * ✅ Je slot er shomoy chole gese (ajker date e) segulo book kora jabe na.
     */
    public function storeManual(Request $request)
    {
        $data = $request->validate([
            'slot_ids'       => ['required', 'array', 'min:1'],
            'slot_ids.*'     => ['integer', 'exists:recurring_slots,id'],
            'ground_id'      => ['nullable', 'integer'],
            'date'           => ['required', 'date_format:Y-m-d', ...($this->canBackdate() ? [] : ['after_or_equal:today'])],
            'days'           => ['nullable', 'integer', 'min:1', 'max:14'],
            'hold_token'     => ['nullable', 'string', 'max:100'],
            'name'           => ['required', 'string', 'max:150'],
            'phone'          => ['required', 'regex:/^01[3-9]\d{8}$/'],
            'payment_method' => ['required', 'in:cash,bkash,nagad,other,free'],
            'free_reason'    => ['nullable', 'string', 'max:200'],
            'transaction_id' => ['nullable', 'string', 'max:100'],
            'amount'         => ['required', 'numeric', 'min:0'],
        ], [
            'slot_ids.required' => 'Please pick at least one slot.',
            'days.max'          => 'You can book up to 14 days at once.',
            'phone.regex'       => 'Enter a valid 11-digit mobile number (01XXXXXXXXX).',
        ]);

        // free booking shudhu admin dite pare; taka 0, tai income / due te kichu jog hoy na
        $free = $data['payment_method'] === 'free';
        if ($free && $request->user()->role !== 'admin') {
            throw ValidationException::withMessages(['payment_method' => 'Only an admin can give a free booking.']);
        }

        $holdSvc   = app(\App\Services\SlotHoldService::class);
        $holdToken = (string) ($data['hold_token'] ?? '');

        // 🔒 Onno keu (public site e) ei slot e booking korche — block (home page er moto)
        if ($holdSvc->isHeldByOther($data['date'], $data['slot_ids'], $holdToken)) {
            throw ValidationException::withMessages([
                'slot_ids' => 'Someone else is booking this slot right now. Please pick another time or try again in a few minutes.',
            ]);
        }

        $result = ['booked' => [], 'skipped' => [], 'ids' => []];

        // transaction id na dile nijer ref: ek booking er shob slot Due / Bookings e ek sathe thake
        $reference = ($data['transaction_id'] ?? null) ?: 'ADM-' . Str::upper(Str::random(8));

        DB::transaction(function () use ($data, $reference, &$result, $free, $request) {
            // ১. Selected slot গুলো lock
            $slots = RecurringSlot::whereIn('id', $data['slot_ids'])
                ->orderBy('start_time')
                ->lockForUpdate()
                ->get();

            if ($slots->count() !== count(array_unique($data['slot_ids']))) {
                throw ValidationException::withMessages([
                    'slot_ids' => 'One or more selected slots no longer exist.',
                ]);
            }

            $this->assertGroundsActive($data['slot_ids']);

            // ২. সব active কিনা
            if ($slots->contains(fn ($s) => ! $s->is_active)) {
                throw ValidationException::withMessages([
                    'slot_ids' => 'One or more selected slots are inactive.',
                ]);
            }

            // ✅ ২.৫ সব slot একই ground-এর কিনা
            $groundIds = $slots->pluck('ground_id')->map(fn ($g) => $g ? (int) $g : null)->unique()->values();
            if ($groundIds->count() > 1) {
                throw ValidationException::withMessages([
                    'slot_ids' => 'Select slots from one ground only.',
                ]);
            }
            $groundId = $groundIds->first();

            // ৪. Contiguous check — মাঝে ফাঁক নেই
            $sorted = $slots->sortBy(fn ($s) => $this->bsToMinutes($s->start_time))->values();
            for ($i = 1; $i < $sorted->count(); $i++) {
                $prev = $sorted[$i - 1];
                $cur  = $sorted[$i];
                if ($this->bsEndMinutes($prev->start_time, $prev->end_time) !== $this->bsToMinutes($cur->start_time)) {
                    throw ValidationException::withMessages([
                        'slot_ids' => 'Selected slots must be continuous (no gaps).',
                    ]);
                }
            }

            // ৫. প্রতিটি date-এর জন্য: closed / time-passed / already-booked check (ek sathe, lock soho)
            $days  = max(1, (int) ($data['days'] ?? 1));
            $start = Carbon::createFromFormat('Y-m-d', $data['date'], 'Asia/Dhaka')->startOfDay();
            $dates = [];
            for ($i = 0; $i < $days; $i++) {
                $dates[] = $start->copy()->addDays($i)->toDateString();
            }

            $status = $this->manualDayStatuses($sorted, $groundId, $dates, true);
            $okDates = array_keys(array_filter($status, fn ($r) => $r === null));

            if (! $okDates) {
                // ekটাও date available na — prothom karon ta error hishebe
                $reason = reset($status);
                $msg = [
                    'closed' => ['date', 'Booking is closed on this date.'],
                    'passed' => ['slot_ids', 'The time for one or more selected slots has already passed. Please pick a later slot.'],
                    'booked' => ['slot_ids', $days > 1
                        ? 'The selected slots are not available on any of those days.'
                        : 'One or more selected slots are already booked. Pick another range.'],
                ][$reason];
                throw ValidationException::withMessages([$msg[0] => $msg[1]]);
            }

            // ৬. প্রতিটি available date-এর প্রতিটি slot-এর জন্য আলাদা booking
            // 💰 admin je taka nilo ta shob row te price onupate bhag hobe (beshi hole price porjonto)
            $manualPrices = [];
            $manualCuts = [];
            foreach ($okDates as $d) {
                $offers = $free ? collect() : Offer::forDate($d);
                foreach ($sorted as $s) {
                    $list = $free ? 0.0 : (float) $s->price;
                    $price = Offer::apply($list, Offer::percentFor($offers, $s));
                    $manualPrices[] = $price;
                    $manualCuts[] = $list - $price;
                }
            }
            $manualPaid = \App\Services\AdvancePayment::split((float) $data['amount'], $manualPrices);
            $rowNo = 0;

            foreach ($okDates as $date) {
                foreach ($sorted as $slot) {
                    do {
                        $code = 'BK-' . strtoupper(Str::random(10));
                    } while (Booking::where('booking_code', $code)->exists());

                    $result['ids'][] = Booking::create([
                        'ground_id'         => $slot->ground_id,
                        'customer_name'     => $data['name'],
                        'customer_phone'    => $data['phone'],
                        'recurring_slot_id' => $slot->id,
                        'sport_id'          => $slot->sport_id,
                        'booking_date'      => $date,
                        'price'             => $manualPrices[$rowNo],
                        'discount_amount'   => $manualCuts[$rowNo],
                        'paid_amount'       => $manualPaid[$rowNo++] ?? 0,
                        'payment_method'    => $data['payment_method'],
                        'free_reason'       => $free ? ($data['free_reason'] ?? null) : null,
                        'free_by'           => $free ? $request->user()->name : null,
                        'transaction_id'    => $reference,
                        'booking_code'      => $code,
                        'status'            => 'confirmed',
                    ])->id;
                }
            }

            $result['booked']  = $okDates;
            $result['skipped'] = array_filter($status, fn ($r) => $r !== null);
        });

        if ($holdToken !== '') {
            $holdSvc->release($data['date'], $holdToken);
        }

        // 📩 customer ke SMS (response er pore, tai admin ke wait korte hoy na)
        // ager date er booking er jonno kono SMS jay na
        $ids = Booking::whereIn('id', $result['ids'])
            ->whereDate('booking_date', '>=', Carbon::now('Asia/Dhaka')->toDateString())
            ->pluck('id')->all();
        if ($ids) {
            dispatch(fn () => \App\Services\SmsService::bookingConfirmed($ids))->afterResponse();
        }

        $label = fn ($d) => Carbon::parse($d)->format('D d M');
        $nBook = count($result['booked']);

        if ($nBook <= 1 && ! $result['skipped']) {
            $msg = 'Booking confirmed.';
        } else {
            $msg = "Booking confirmed for {$nBook} day" . ($nBook > 1 ? 's' : '') . ' (' . implode(', ', array_map($label, $result['booked'])) . ').';
            if ($result['skipped']) {
                $why = ['closed' => 'closed', 'passed' => 'time passed', 'booked' => 'already booked'];
                $msg .= ' Skipped: ' . implode(', ', array_map(
                    fn ($d, $r) => $label($d) . ' (' . ($why[$r] ?? $r) . ')',
                    array_keys($result['skipped']),
                    $result['skipped']
                )) . '.';
            }
        }

        return redirect()
            ->route('admin.book-slot.create', ['date' => $data['date']])
            ->with('success', $msg);
    }

    /**
     * Prottek date er jonno: null = book kora jabe, naile 'closed' | 'passed' | 'booked'.
     *
     * @param  \Illuminate\Support\Collection  $sorted   start_time onujayi sajano, same ground er slot
     * @param  array<int,string>  $dates                   Y-m-d
     * @return array<string,?string>
     */
    private function manualDayStatuses($sorted, ?int $groundId, array $dates, bool $lock): array
    {
        $first = $sorted->first();
        $last  = $sorted->last();
        $from  = $dates[0];
        $to    = $dates[count($dates) - 1];

        // PHP te minute diye milai: end 00:00 (raat 12 ta) SQL compare e dhora porto na
        [$from_, $to_] = [$this->bsToMinutes($first->start_time), $this->bsEndMinutes($last->start_time, $last->end_time)];
        $overlapQ = RecurringSlot::query()
            ->when(
                $groundId,
                fn ($q) => $q->where('ground_id', $groundId),
                fn ($q) => $q->whereNull('ground_id')
            )
            ->orderBy('id');
        if ($lock) {
            $overlapQ->lockForUpdate();
        }
        $overlapIds = $overlapQ->get(['id', 'start_time', 'end_time'])
            ->filter(fn ($s) => $this->bsToMinutes($s->start_time) < $to_ && $this->bsEndMinutes($s->start_time, $s->end_time) > $from_)
            ->map(fn ($s) => (int) $s->id)->values()->all();

        $closed = ClosedDate::whereDate('closed_date', '>=', $from)->whereDate('closed_date', '<=', $to)
            ->where(fn ($q) => $q->whereNull('ground_id')->when($groundId, fn ($w) => $w->orWhere('ground_id', $groundId)))
            ->get()
            ->filter(fn ($c) => $sorted->contains(fn ($s) => $c->covers($groundId, $s->start_time, $s->end_time)))
            ->mapWithKeys(fn ($c) => [Carbon::parse($c->closed_date)->toDateString() => true])->all();

        $bookedQ = Booking::whereIn('recurring_slot_id', $overlapIds)
            ->whereIn('status', ['pending', 'confirmed'])
            ->whereDate('booking_date', '>=', $from)
            ->whereDate('booking_date', '<=', $to);
        if ($lock) {
            $bookedQ->lockForUpdate();
        }
        $booked = $bookedQ->pluck('booking_date')
            ->mapWithKeys(fn ($d) => [Carbon::parse($d)->toDateString() => true])->all();

        $today    = Carbon::now('Asia/Dhaka')->toDateString();
        $backdate = $this->canBackdate();

        $out = [];
        foreach ($dates as $d) {
            $out[$d] = isset($closed[$d]) ? 'closed'
                : (! ($backdate && $d < $today) && $this->anySlotPassed($sorted, $d) ? 'passed'
                : (isset($booked[$d]) ? 'booked' : null));
        }

        return $out;
    }

    /**
     * Multi-day booking er age: kon kon date e slot gulo free ta dekhay (Book Slot page er preview).
     */
    public function checkDays(Request $request)
    {
        $data = $request->validate([
            'slot_ids'   => ['required', 'array', 'min:1', 'max:24'],
            'slot_ids.*' => ['integer'],
            'date'       => ['required', 'date_format:Y-m-d'],
            'days'       => ['required', 'integer', 'min:1', 'max:14'],
        ]);

        $slots = RecurringSlot::whereIn('id', $data['slot_ids'])->where('is_active', true)->onActiveGround()->get();
        if ($slots->isEmpty() || $slots->count() !== count(array_unique($data['slot_ids']))) {
            return response()->json(['days' => []]);
        }

        $groundIds = $slots->pluck('ground_id')->map(fn ($g) => $g ? (int) $g : null)->unique();
        if ($groundIds->count() > 1) {
            return response()->json(['days' => []]);
        }

        $sorted = $slots->sortBy(fn ($s) => $this->bsToMinutes($s->start_time))->values();
        $start  = Carbon::createFromFormat('Y-m-d', $data['date'], 'Asia/Dhaka')->startOfDay();
        $dates  = [];
        for ($i = 0; $i < (int) $data['days']; $i++) {
            $dates[] = $start->copy()->addDays($i)->toDateString();
        }

        $status = $this->manualDayStatuses($sorted, $groundIds->first(), $dates, false);

        $total = function ($d) use ($sorted) {
            $offers = Offer::forDate($d);

            return $sorted->sum(fn ($s) => Offer::apply((float) $s->price, Offer::percentFor($offers, $s)));
        };

        return response()->json([
            'days' => collect($dates)->map(fn ($d) => [
                'total'  => $total($d),
                'date'   => $d,
                'label'  => Carbon::parse($d)->format('D, d M'),
                'ok'     => $status[$d] === null,
                'reason' => $status[$d],
            ])->values(),
        ]);
    }

    // ---------------- helpers for Book Slot page ----------------

    private function canBackdate(): bool
    {
        return auth()->user()?->role === 'admin';
    }

    private function assertGroundsActive(array $slotIds): void
    {
        $ids = array_unique(array_map('intval', $slotIds));
        if (RecurringSlot::whereIn('id', $ids)->onActiveGround()->count() !== count($ids)) {
            throw ValidationException::withMessages([
                'slot_ids' => 'This ground is inactive and cannot be booked.',
                'slot_id'  => 'This ground is inactive and cannot be booked.',
            ]);
        }
    }

    private function bsToMinutes($time): int
    {
        $parts = explode(':', substr((string) $time, 0, 5));
        return ((int) ($parts[0] ?? 0)) * 60 + (int) ($parts[1] ?? 0);
    }

    private function bsEndMinutes($start, $end): int
    {
        $s = $this->bsToMinutes($start);
        $e = $this->bsToMinutes($end);
        return $e <= $s ? 1440 : $e;
    }

    /**
     * Ekhon (Asia/Dhaka) koyta minute holo — 0..1439
     */
    private function bsNowMinutes(): int
    {
        $now = Carbon::now('Asia/Dhaka');
        return ((int) $now->format('G')) * 60 + (int) $now->format('i');
    }

    /**
     * ❌ Ei date e kono slot er start time chole gese kina?
     * - Ager date hole shob slot-i passed
     * - Ajker date hole start time <= ekhon hole passed
     * - Porer date hole kono slot passed na
     */
    private function anySlotPassed($slots, string $date): bool
    {
        $today = Carbon::now('Asia/Dhaka')->toDateString();

        if ($date < $today) {
            return true;
        }
        if ($date > $today) {
            return false;
        }

        $nowMin = $this->bsNowMinutes();
        foreach ($slots as $slot) {
            if ($this->bsToMinutes($slot->start_time) <= $nowMin) {
                return true;
            }
        }

        return false;
    }

    /**
     * Ekta date er sob active slot. Kono ground e booking thakle
     * shudhu SAME ground er SAME / OVERLAPPING time er slot booked dekhay.
     * ✅ Prottek slot e ground_id + ground_name o thake.
     * ✅ Fast: shudhu dorkari column, ground filter query te, O(1) lookup.
     * ❌ Book na howa slot er shomoy chole gele list theke HIDE (ajker date e).
     * ✅ Book howa slot (pending/confirmed) list e thakbe.
     */
    private function bookSlotList(string $date, ?int $groundFilter = null, ?string $holdToken = null): array
    {
        $today      = Carbon::now('Asia/Dhaka')->toDateString();
        $isToday    = $date === $today;
        $isPastDate = $date < $today;
        $nowMin     = $this->bsNowMinutes();

        $slots = RecurringSlot::query()
            ->with('sport:id,name')
            ->where('is_active', true)
            ->onActiveGround()
            ->when($groundFilter, fn ($q) => $q->where('ground_id', $groundFilter))
            ->orderBy('start_time')
            ->orderBy('id')
            ->get(['id', 'sport_id', 'ground_id', 'start_time', 'end_time', 'price']);

        if ($slots->isEmpty()) {
            return [];
        }

        $groundNames = Ground::pluck('name', 'id');
        $offers      = Offer::forDate($date);

        $rows = Booking::query()
            ->join('recurring_slots', 'recurring_slots.id', '=', 'bookings.recurring_slot_id')
            ->whereDate('bookings.booking_date', $date)
            ->whereIn('bookings.status', ['pending', 'confirmed'])
            ->when($groundFilter, fn ($q) => $q->where('recurring_slots.ground_id', $groundFilter))
            ->orderByDesc('bookings.id')
            ->get([
                'bookings.recurring_slot_id',
                'bookings.status',
                'bookings.customer_name',
                'recurring_slots.ground_id as slot_ground_id',
                'recurring_slots.start_time as slot_start',
                'recurring_slots.end_time as slot_end',
            ]);

        // slot_id => booking (latest), ground_id => [bookings]
        $bySlot   = [];
        $byGround = [];
        foreach ($rows as $b) {
            $item = [
                'slot_id' => (int) $b->recurring_slot_id,
                'start'   => $this->bsToMinutes($b->slot_start),
                'end'     => $this->bsEndMinutes($b->slot_start, $b->slot_end),
                'status'  => $b->status,
                'name'    => $b->customer_name,
            ];
            $bySlot[$item['slot_id']] ??= $item;
            $byGround[(int) $b->slot_ground_id][] = $item;
        }

        // 🔒 Public site e kew book e click kore rakhle (hold) — admin page e-o "On hold" dekhabe (nijer hold bad)
        $holds = $isPastDate ? [] : app(\App\Services\SlotHoldService::class)->othersHolds($date, $holdToken);

        return $slots->map(function ($slot) use ($offers, $bySlot, $byGround, $groundNames, $isToday, $isPastDate, $nowMin, $holds) {
            $s          = $this->bsToMinutes($slot->start_time);
            $e          = $this->bsEndMinutes($slot->start_time, $slot->end_time);
            $slotGround = $slot->ground_id ? (int) $slot->ground_id : null;

            $active = $bySlot[(int) $slot->id] ?? null;

            if (! $active) {
                // ✅ shudhu same ground er overlapping booking
                foreach ($byGround[(int) $slotGround] ?? [] as $b) {
                    if ($s < $b['end'] && $e > $b['start']) {
                        $active = $b;
                        break;
                    }
                }
            }

            // ❌ Book hoy ni + shomoy chole gese → list theke hide (book kora jabe na)
            if (! $active && (($isPastDate && ! $this->canBackdate()) || ($isToday && $s <= $nowMin))) {
                return null;
            }

            $heldUntil = 0;
            if (! $active) {
                foreach ($holds as $h) {
                    if ((int) $h['ground'] === (int) $slotGround && $s < (int) $h['end'] && $e > (int) $h['start']) {
                        $heldUntil = max($heldUntil, (int) ($h['expires'] ?? 0));
                    }
                }
            }

            $percent = Offer::percentFor($offers, $slot);

            return [
                'id'                     => $slot->id,
                'sport_id'               => $slot->sport_id,
                'sport_name'             => $slot->sport?->name,
                'is_held'                => $heldUntil > 0,
                'held_until'             => $heldUntil > 0 ? $heldUntil : null,
                'ground_id'              => $slotGround,
                'ground_name'            => $slotGround ? ($groundNames[$slotGround] ?? null) : null,
                'start_time'             => substr((string) $slot->start_time, 0, 5),
                'end_time'               => substr((string) $slot->end_time, 0, 5),
                'price'                  => Offer::apply((float) $slot->price, $percent),
                'old_price'              => $percent ? (float) $slot->price : null,
                'offer_percent'          => $percent ?: null,
                'booked'                 => (bool) $active,
                'booking_status'         => $active['status'] ?? null,
                'booked_by_name'         => $active['name'] ?? null,
                'blocked_by_other_sport' => $active && $active['slot_id'] !== (int) $slot->id,
            ];
        })->filter()->values()->all();
    }
}