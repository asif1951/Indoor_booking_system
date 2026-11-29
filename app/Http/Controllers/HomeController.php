<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\ClosedDate;
use App\Models\Gallery;
use App\Models\Ground;
use App\Models\RecurringSlot;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class HomeController extends Controller
{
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
     * Ekta nirdisto date er slot list banay.
     * - Sob active slot ashe (GROUND: shudhu active ground er slot)
     * - Kono slot e booking thakle, SAME GROUND er SAME / OVERLAPPING time er slot booked dekhay
     * - Past gulo is_past = true
     * - booking_status (pending / confirmed)
     * - booked_by_name — customer name
     */
    private function buildSlotsForDate(string $date): array
    {
        $now        = Carbon::now('Asia/Dhaka');
        $today      = $now->toDateString();
        $nowTime    = $now->format('H:i:s');
        $isToday    = $date === $today;
        $isPastDate = $date < $today;

        $slots = RecurringSlot::with(['sport:id,name', 'ground:id,name']) // GROUND
            ->where('is_active', true)
            // GROUND: inactive ground er slot public e dekhabe na (ground_id null hole purono slot, tai dekhabe)
            ->where(function ($q) {
                $q->whereNull('ground_id')
                  ->orWhereHas('ground', fn ($g) => $g->where('is_active', true));
            })
            // ->whereHas('sport', fn ($q) => $q->where('is_active', true)) // inactive sport er slot lukate chaile eta on koro
            ->orderBy('start_time')
            ->orderBy('id')
            ->get();

        // 🔒 Ei date er sob active booking (pending/confirmed) — MAATRO 1 ta query
        $bookings = Booking::query()
            ->join('recurring_slots', 'recurring_slots.id', '=', 'bookings.recurring_slot_id')
            ->whereDate('bookings.booking_date', $date)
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

        return $slots
            ->map(function ($slot) use ($bookings, $isToday, $isPastDate, $nowTime) {
                $start = Carbon::parse($slot->start_time)->format('H:i:s');

                if ($isPastDate) {
                    $isPast = true;
                } elseif ($isToday) {
                    $isPast = $start <= $nowTime;
                } else {
                    $isPast = false;
                }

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

                return [
                    'id'             => $slot->id,
                    'start_time'     => Carbon::parse($slot->start_time)->format('H:i'),
                    'end_time'       => Carbon::parse($slot->end_time)->format('H:i'),
                    'price'          => (float) $slot->price,
                    'is_booked'      => $isBooked,
                    'is_past'        => $isPast,
                    'available'      => ! $isBooked && ! $isPast,

                    // Backend-driven status + customer name
                    'booking_status' => $isBooked ? $activeBooking['status'] : null,   // pending | confirmed
                    'booked_by_name' => $isBooked ? $activeBooking['name'] : null,

                    // onno slot er booking er karone block hole true
                    'blocked_by_other_sport' => $isBooked && $activeBooking['slot_id'] !== (int) $slot->id,

                    'sport_id'       => $slot->sport_id,
                    'sport_name'     => $slot->sport?->name,

                    // GROUND
                    'ground_id'      => $slot->ground_id,
                    'ground_name'    => $slot->ground?->name,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Ei date e koyta slot available (not booked + not past)
     */
    private function availableCountForDate(string $date): int
    {
        return $this->countAvailable($this->buildSlotsForDate($date));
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
     * Home page
     */
    public function index(Request $request)
    {
        $now   = Carbon::now('Asia/Dhaka');
        $today = $now->toDateString();

        $date = $request->query('date', $today);
        try {
            $date = Carbon::createFromFormat('Y-m-d', $date, 'Asia/Dhaka')->toDateString();
        } catch (\Throwable $e) {
            $date = $today;
        }

        $closed = ClosedDate::whereDate('closed_date', $date)->exists();

        // ⚡ ekbar-i build, closed hole build-i kori na
        $slots          = $closed ? [] : $this->buildSlotsForDate($date);
        $availableCount = $closed ? 0 : $this->countAvailable($slots);

        return Inertia::render('Welcome', [
            'today'          => $now->format('D, M d, Y'),
            'selectedDate'   => $date,
            'closed'         => $closed,
            'slots'          => $slots,
            'availableCount' => $availableCount,
            // ⚡ gallery te limit (page halka hoy)
            'galleryImages'  => Gallery::latest()->limit(30)->get(),
            // ✅ booking drawer er optional category list (manage_sports table theke)
            'sports'         => DB::table('manage_sports')
                                    ->where('is_active', 1)
                                    ->orderBy('name')
                                    ->get(['id', 'name']),
            // GROUND: active ground list (sort order onujayi)
            'grounds'        => Ground::where('is_active', true)
                                    ->orderBy('sort_order')
                                    ->orderBy('id')
                                    ->get(['id', 'name']),
        ]);
    }

    /**
     * AJAX endpoint — date change korle ekhane theke slot ashe
     */
    public function slots(Request $request)
    {
        $request->validate([
            'date' => 'required|date_format:Y-m-d',
        ]);

        $date   = $request->query('date');
        $closed = ClosedDate::whereDate('closed_date', $date)->exists();

        $slots          = $closed ? [] : $this->buildSlotsForDate($date);
        $availableCount = $closed ? 0 : $this->countAvailable($slots);

        return response()->json([
            'date'           => $date,
            'closed'         => $closed,
            'slots'          => $slots,
            'availableCount' => $availableCount,
            'label'          => Carbon::createFromFormat('Y-m-d', $date, 'Asia/Dhaka')->format('D, M d, Y'),
        ]);
    }
}