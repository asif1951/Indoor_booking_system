<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\ClosedDate;
use App\Models\RecurringSlot;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
     * AJAX — available slots for a date
     */
    public function available(Request $request)
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);

        $date = $data['date'];

        $closedG = ClosedDate::closedGrounds($date);
        if ($closedG['all']) {
            return response()->json(['closed' => true, 'slots' => []]);
        }

        // Booked slot gulor time range (sob sport) — 1 query
        $bookedRanges = Booking::query()
            ->join('recurring_slots', 'recurring_slots.id', '=', 'bookings.recurring_slot_id')
            ->where('bookings.booking_date', $date)
            ->whereIn('bookings.status', ['pending', 'confirmed'])
            ->get(['recurring_slots.start_time as s', 'recurring_slots.end_time as e'])
            ->map(fn ($r) => [substr($r->s, 0, 8), substr($r->e, 0, 8)])
            ->all();

        $isToday = $date === today()->toDateString();
        $nowTime = now()->format('H:i:s');

        $slots = RecurringSlot::where('is_active', true)
            ->onActiveGround()
            ->when($closedG['ids'], fn ($q) => $q->where(fn ($w) => $w->whereNull('ground_id')->orWhereNotIn('ground_id', $closedG['ids'])))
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

            if (! $lockedSlot->is_active || ! RecurringSlot::whereKey($lockedSlot->id)->onActiveGround()->exists()) {
                throw ValidationException::withMessages([
                    'slot' => 'এই slot এখন booking-এর জন্য চালু নেই।',
                ]);
            }

            if (ClosedDate::isClosedFor($data['booking_date'], $lockedSlot->ground_id)) {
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
                ->where('booking_date', $data['booking_date'])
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