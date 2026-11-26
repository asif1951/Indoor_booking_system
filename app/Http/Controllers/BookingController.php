<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\ClosedDate;
use App\Models\RecurringSlot;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class BookingController extends Controller
{
    /**
     * Booking form page
     */
    public function index()
    {
        return Inertia::render('Booking/Index');
    }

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
     * 🔒 Slot + tar SAME/OVERLAPPING time er sob sport er slot ekshathe lock kore.
     * Sob time id age sort kore lock hoy, tai deadlock hoy na.
     *
     * @return array{0: RecurringSlot, 1: array<int>}  [lockedSlot, overlappingSlotIds (nijer id soho)]
     */
    private function lockOverlappingSlots(int $slotId): array
    {
        $slot = RecurringSlot::findOrFail($slotId);

        $ids = RecurringSlot::where('start_time', '<', $slot->end_time)
            ->where('end_time', '>', $slot->start_time)
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (! in_array((int) $slot->id, $ids, true)) {
            $ids[] = (int) $slot->id;
        }

        $lockedSlot = RecurringSlot::whereKey($slotId)->lockForUpdate()->firstOrFail();

        return [$lockedSlot, $ids];
    }

    /**
     * 🔒 ✅ NOTUN — Onek gulo selected slot + tader SAME/OVERLAPPING (shob sport er) slot ekshathe lock kore.
     * Midnight (12 AM) end hishab kora hoy PHP te, tai 11PM–12AM slot o thikmoto overlap ধরে.
     * Id sort kore lock hoy, tai deadlock hoy na.
     *
     * @param  array<int>  $slotIds
     * @return array{0: \Illuminate\Support\Collection, 1: array<int>}  [lockedSelectedSlots (time onujayi sorted), overlappingSlotIds]
     */
    private function lockSlotsWithOverlaps(array $slotIds): array
    {
        $all = RecurringSlot::get(['id', 'start_time', 'end_time']);
        $selected = $all->whereIn('id', $slotIds);

        $ids = [];
        foreach ($all as $other) {
            $os = $this->toMinutes($other->start_time);
            $oe = $this->endMinutes($other->start_time, $other->end_time);

            foreach ($selected as $s) {
                $ss = $this->toMinutes($s->start_time);
                $se = $this->endMinutes($s->start_time, $s->end_time);

                if ($os < $se && $oe > $ss) {
                    $ids[] = (int) $other->id;
                    break;
                }
            }
        }

        foreach ($slotIds as $id) {
            $ids[] = (int) $id;
        }

        $ids = array_values(array_unique($ids));
        sort($ids);

        $locked = RecurringSlot::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();

        $lockedSelected = $locked
            ->whereIn('id', $slotIds)
            ->sortBy(fn ($s) => $this->toMinutes($s->start_time))
            ->values();

        return [$lockedSelected, $ids];
    }

    /**
     * AJAX — available slots for a date
     */
    public function available(Request $request)
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);

        $date = $data['date'];

        if (ClosedDate::whereDate('closed_date', $date)->exists()) {
            return response()->json(['closed' => true, 'slots' => []]);
        }

        // Booked slot gulor time range (sob sport) — 1 query
        $bookedRanges = Booking::query()
            ->join('recurring_slots', 'recurring_slots.id', '=', 'bookings.recurring_slot_id')
            ->whereDate('bookings.booking_date', $date)
            ->whereIn('bookings.status', ['pending', 'confirmed'])
            ->get(['recurring_slots.start_time as s', 'recurring_slots.end_time as e'])
            ->map(fn ($r) => [substr($r->s, 0, 8), substr($r->e, 0, 8)])
            ->all();

        $isToday = $date === today()->toDateString();
        $nowTime = now()->format('H:i:s');

        $slots = RecurringSlot::where('is_active', true)
            ->orderBy('start_time')
            ->get()
            ->map(function ($slot) use ($bookedRanges, $isToday, $nowTime) {
                $past = $isToday && $slot->start_time <= $nowTime;

                $s = substr($slot->start_time, 0, 8);
                $e = substr($slot->end_time, 0, 8);

                $blocked = false;
                foreach ($bookedRanges as [$bs, $be]) {
                    if ($s < $be && $e > $bs) {
                        $blocked = true;
                        break;
                    }
                }

                return [
                    'id' => $slot->id,
                    'start_time' => substr($slot->start_time, 0, 5),
                    'end_time' => substr($slot->end_time, 0, 5),
                    'price' => $slot->price,
                    'available' => !$blocked && !$past,
                ];
            });

        return response()->json(['closed' => false, 'slots' => $slots]);
    }

    /**
     * ✅ Main booking submit — Welcome.vue theke call hoy
     * POST /booking/quick
     *
     * ✅ Ekhon ek ba ekadhik (joto ghonta user chay) CONTINUOUS slot ekshathe book kora jay.
     *    Prottek slot er jonno ekta kore booking row toiri hoy (customer, payment, transaction ager moto same).
     *
     * Professional multi-step flow:
     * 1. DB::transaction + lockForUpdate — race condition prevent
     * 2. All validations (slot active, continuous, closed, past time, already booked — SOB SPORT er overlap soho)
     * 3. Screenshot upload (ekbar)
     * 4. Create booking(s) as 'pending' (payment verify hoyni)
     * 5. Admin confirm korle 'confirmed' hobe
     */
    public function quickStore(Request $request)
    {
        // ✅ Validation
        $data = $request->validate([
            'slot_id'        => ['required', 'integer', 'exists:recurring_slots,id'],
            'slot_ids'       => ['nullable', 'array', 'max:48'],          // safety cap (ekdin e 48 er beshi slot hoy na)
            'slot_ids.*'     => ['integer', 'exists:recurring_slots,id'],
            'sport_id'       => ['nullable', 'integer', 'exists:manage_sports,id'],
            'date'           => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'name'           => ['required', 'string', 'max:150'],
            'phone'          => ['required', 'regex:/^01[3-9]\d{8}$/'],
            'payment_method' => ['required', 'in:bkash,nagad'],
            'transaction_id' => ['required', 'string', 'min:6', 'max:100'],
            'amount'         => ['required', 'numeric', 'min:0'],
            'screenshot'     => ['nullable', 'image', 'max:4096'],
        ]);

        // slot_ids na pathale ager moto sudhu slot_id
        $slotIds = collect($data['slot_ids'] ?? [])
            ->push($data['slot_id'])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        try {
            $bookings = DB::transaction(function () use ($data, $request, $slotIds) {

                // 🔒 Row lock — selected slot gulo + same time er sob sport er slot lock
                [$slots, $overlapIds] = $this->lockSlotsWithOverlaps($slotIds);

                if ($slots->count() !== count($slotIds)) {
                    throw ValidationException::withMessages([
                        'slot_ids' => 'নির্বাচিত slot পাওয়া যায়নি।',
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

                // 2) Slot gulo continuous kina (ekta shesh hole porerta shuru hobe)
                for ($i = 1; $i < $slots->count(); $i++) {
                    $prev = $slots[$i - 1];
                    $cur  = $slots[$i];

                    if ($this->endMinutes($prev->start_time, $prev->end_time) !== $this->toMinutes($cur->start_time)) {
                        throw ValidationException::withMessages([
                            'slot_ids' => 'নির্বাচিত slot গুলো একটানা (continuous) হতে হবে।',
                        ]);
                    }
                }

                // 3) Closed date kina
                if (ClosedDate::whereDate('closed_date', $data['date'])->exists()) {
                    throw ValidationException::withMessages([
                        'date' => 'এই তারিখে booking বন্ধ।',
                    ]);
                }

                // 4) Today + past time kina
                if ($data['date'] === today()->toDateString()) {
                    $nowTime = now()->format('H:i:s');
                    foreach ($slots as $slot) {
                        if ($slot->start_time <= $nowTime) {
                            throw ValidationException::withMessages([
                                'slot_id' => 'এই slot-এর সময় শুরু হয়ে গেছে।',
                            ]);
                        }
                    }
                }

                // 5) Already booked kina — nijer slot + onno sport er overlapping slot, dutoi check
                $alreadyBooked = Booking::whereIn('recurring_slot_id', $overlapIds)
                    ->whereDate('booking_date', $data['date'])
                    ->whereIn('status', ['pending', 'confirmed'])
                    ->lockForUpdate()
                    ->exists();

                if ($alreadyBooked) {
                    throw ValidationException::withMessages([
                        'slot_id' => 'এই slot ইতিমধ্যে booking করা হয়েছে।',
                    ]);
                }

                // 6) Screenshot upload (ekbar-i, shob row te same path)
                $screenshotPath = null;
                if ($request->hasFile('screenshot')) {
                    $screenshotPath = $request->file('screenshot')
                        ->store('bookings/screenshots', 'public');
                }

                // 7) Prottek slot er jonno ekta booking — PENDING (admin verify korbe)
                $created = [];
                foreach ($slots as $slot) {
                    $created[] = Booking::create([
                        'customer_name'     => $data['name'],
                        'customer_phone'    => $data['phone'],
                        'recurring_slot_id' => $slot->id,
                        // user category select korle seta, na hole slot er nijer sport_id (null hote pare)
                        'sport_id'          => $data['sport_id'] ?? $slot->sport_id,
                        'booking_date'      => $data['date'],
                        'price'             => $slot->price,   // 🔒 price DB theke (client er amount trust kora hoy na)
                        'payment_method'    => $data['payment_method'],
                        'transaction_id'    => $data['transaction_id'],
                        'screenshot_path'   => $screenshotPath,
                        'booking_code'      => 'BK-' . Str::upper(Str::random(10)),
                        'status'            => 'pending', // ✅ pending — admin confirm korbe
                    ]);
                }

                return $created;
            });

        } catch (ValidationException $e) {
            throw $e; // Inertia automatic errors pathabe
        } catch (\Illuminate\Database\QueryException $e) {
            // Unique index violation (jodi migration run kora thake)
            if ($e->getCode() === '23000') {
                throw ValidationException::withMessages([
                    'slot_id' => 'এই slot ইতিমধ্যে booking করা হয়েছে।',
                ]);
            }
            throw $e;
        }

        // ✅ Success — JSON return (frontend bookingDone=true set kore)
        return response()->json([
            'success'       => true,
            'booking_code'  => $bookings[0]->booking_code,
            'booking_codes' => collect($bookings)->pluck('booking_code')->all(),
            'booking_id'    => $bookings[0]->id,
            'booking_ids'   => collect($bookings)->pluck('id')->all(),
            'slots_booked'  => count($bookings),
        ]);
    }

    /**
     * Simple store (for Booking/Index page — no payment)
     * POST /bookings/{slot}
     */
    public function store(Request $request, RecurringSlot $slot)
    {
        $data = $request->validate([
            'customer_name'  => ['required', 'string', 'max:150'],
            'customer_phone' => ['required', 'string', 'max:30'],
            'booking_date'   => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);

        $booking = DB::transaction(function () use ($data, $slot) {
            [$lockedSlot, $overlapIds] = $this->lockOverlappingSlots((int) $slot->id);

            if (! $lockedSlot->is_active) {
                throw ValidationException::withMessages([
                    'slot' => 'এই slot এখন booking-এর জন্য চালু নেই।',
                ]);
            }

            if (ClosedDate::whereDate('closed_date', $data['booking_date'])->exists()) {
                throw ValidationException::withMessages([
                    'booking_date' => 'এই তারিখে booking বন্ধ।',
                ]);
            }

            if (
                $data['booking_date'] === today()->toDateString()
                && $lockedSlot->start_time <= now()->format('H:i:s')
            ) {
                throw ValidationException::withMessages([
                    'slot' => 'এই slot-এর সময় শুরু হয়ে গেছে।',
                ]);
            }

            $alreadyBooked = Booking::whereIn('recurring_slot_id', $overlapIds)
                ->whereDate('booking_date', $data['booking_date'])
                ->whereIn('status', ['pending', 'confirmed'])
                ->lockForUpdate()
                ->exists();

            if ($alreadyBooked) {
                throw ValidationException::withMessages([
                    'slot' => 'এই slot ইতিমধ্যে booking করা হয়েছে।',
                ]);
            }

            return Booking::create([
                'customer_name'     => $data['customer_name'],
                'customer_phone'    => $data['customer_phone'],
                'recurring_slot_id' => $lockedSlot->id,
                'sport_id'          => $lockedSlot->sport_id,   // 👈 NOTUN — sport_id save
                'booking_date'      => $data['booking_date'],
                'price'             => $lockedSlot->price,
                'booking_code'      => 'BK-' . Str::upper(Str::random(10)),
                'status'            => 'confirmed',
            ]);
        });

        return redirect()->route('booking.confirmation', [
            'code' => $booking->booking_code,
        ]);
    }
}