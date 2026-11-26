<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\RecurringSlot;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class SlotController extends Controller
{
    public function index(Request $request)
    {
        // ⚡ stats: ১টি query
        $stats = RecurringSlot::selectRaw('COUNT(*) as total, COALESCE(SUM(is_active), 0) as active')->first();

        // ⚡ শুধু দরকারি কলাম
        $slots = RecurringSlot::orderBy('start_time')
            ->orderBy('id')
            ->get(['id', 'start_time', 'end_time', 'price', 'is_active'])
            ->map(fn (RecurringSlot $slot) => [
                'id'         => $slot->id,
                'start_time' => $slot->start_time,
                'end_time'   => $slot->end_time,
                'price'      => $slot->price,
                'is_active'  => (bool) $slot->is_active,
            ]);

        return Inertia::render('Admin/Slots/Index', [
            'slots' => $slots,
            'stats' => [
                'total_slots'  => (int) $stats->total,
                'active_slots' => (int) $stats->active,
            ],
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'start_time' => ['required', 'date_format:H:i'],
            'end_time'   => ['required', 'date_format:H:i'],
            'price'      => ['required', 'numeric', 'min:0', 'max:9999999'],
        ]);

        $start = Carbon::createFromFormat('H:i', $data['start_time']);
        $end   = Carbon::createFromFormat('H:i', $data['end_time']);

        if ($end->equalTo($start)) {
            throw ValidationException::withMessages([
                'end_time' => 'Start and end time cannot be the same.',
            ]);
        }

        if ($end->lessThan($start)) {
            $end->addDay();
        }

        $data['start_time'] .= ':00';
        $data['end_time']   .= ':00';

        if ($this->hasOverlap($data['start_time'], $data['end_time'])) {
            throw ValidationException::withMessages([
                'start_time' => 'This time overlaps with another active slot.',
            ]);
        }

        RecurringSlot::create($data + ['is_active' => true]);

        return redirect()
            ->route('admin.slots.index')
            ->with('success', 'Slot created successfully.');
    }

    public function update(Request $request, RecurringSlot $slot)
    {
        $data = $request->validate([
            'start_time' => ['required', 'date_format:H:i'],
            'end_time'   => ['required', 'date_format:H:i'],
            'price'      => ['required', 'numeric', 'min:0', 'max:9999999'],
            'is_active'  => ['required', 'boolean'],
        ]);

        $start = Carbon::createFromFormat('H:i', $data['start_time']);
        $end   = Carbon::createFromFormat('H:i', $data['end_time']);

        if ($end->equalTo($start)) {
            throw ValidationException::withMessages([
                'end_time' => 'Start and end time cannot be the same.',
            ]);
        }

        if ($end->lessThan($start)) {
            $end->addDay();
        }

        $data['start_time'] .= ':00';
        $data['end_time']   .= ':00';

        if ($data['is_active']) {
            if ($this->hasOverlap($data['start_time'], $data['end_time'], $slot->id)) {
                throw ValidationException::withMessages([
                    'start_time' => 'This time overlaps with another active slot.',
                ]);
            }
        } else {
            $hasFutureBookings = Booking::where('recurring_slot_id', $slot->id)
                ->whereDate('booking_date', '>=', today())
                ->whereIn('status', ['pending', 'confirmed'])
                ->exists();

            if ($hasFutureBookings) {
                throw ValidationException::withMessages([
                    'is_active' => 'Please cancel or resolve future bookings first.',
                ]);
            }
        }

        $slot->update($data);

        return redirect()
            ->route('admin.slots.index')
            ->with('success', 'Slot updated successfully.');
    }

    public function destroy(RecurringSlot $slot)
    {
        $hasFutureBookings = Booking::where('recurring_slot_id', $slot->id)
            ->whereDate('booking_date', '>=', today())
            ->whereIn('status', ['pending', 'confirmed'])
            ->exists();

        if ($hasFutureBookings) {
            throw ValidationException::withMessages([
                'error' => 'Please cancel or resolve future bookings first.',
            ]);
        }

        $slot->update(['is_active' => false]);

        return redirect()
            ->route('admin.slots.index')
            ->with('success', 'Slot deactivated successfully.');
    }

    public function bulkStatus(Request $request)
    {
        $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $makeActive = $request->boolean('is_active');

        // ⚡ সব slot একবারে load — তারপর memory-তে compare
        $all = RecurringSlot::orderBy('start_time')->orderBy('id')->get();
        $changed = 0;
        $skipped = 0;

        if ($makeActive) {
            // active slot গুলোর intervals আগেই বের করে রাখি
            $activeIntervals = [];
            foreach ($all as $s) {
                if ((bool) $s->is_active) {
                    $activeIntervals[] = [
                        'id' => $s->id,
                        's'  => $this->toMinutes($s->start_time),
                        'e'  => $this->normEnd($s->start_time, $s->end_time),
                    ];
                }
            }

            foreach ($all as $slot) {
                if ((bool) $slot->is_active === $makeActive) continue;

                $ns = $this->toMinutes($slot->start_time);
                $ne = $this->normEnd($slot->start_time, $slot->end_time);

                $overlap = false;
                foreach ($activeIntervals as $iv) {
                    if ($ns < $iv['e'] && $ne > $iv['s']) { $overlap = true; break; }
                }

                if ($overlap) { $skipped++; continue; }

                $slot->update(['is_active' => true]);
                $activeIntervals[] = ['id' => $slot->id, 's' => $ns, 'e' => $ne];
                $changed++;
            }
        } else {
            foreach ($all as $slot) {
                if ((bool) $slot->is_active === $makeActive) continue;

                $hasFutureBookings = Booking::where('recurring_slot_id', $slot->id)
                    ->whereDate('booking_date', '>=', today())
                    ->whereIn('status', ['pending', 'confirmed'])
                    ->exists();

                if ($hasFutureBookings) { $skipped++; continue; }

                $slot->update(['is_active' => false]);
                $changed++;
            }
        }

        $message = $changed . ' slot' . ($changed === 1 ? '' : 's')
            . ($makeActive ? ' activated.' : ' deactivated.');

        if ($skipped > 0) {
            $message .= ' ' . $skipped . ' skipped ' . ($makeActive
                ? '(overlaps with another active slot).'
                : '(has future bookings).');
        }

        return redirect()
            ->route('admin.slots.index')
            ->with('success', $message);
    }

    public function permanentDelete(RecurringSlot $slot)
    {
        $hasFutureBookings = Booking::where('recurring_slot_id', $slot->id)
            ->whereDate('booking_date', '>=', today())
            ->whereIn('status', ['pending', 'confirmed'])
            ->exists();

        if ($hasFutureBookings) {
            throw ValidationException::withMessages([
                'error' => 'This slot has future bookings. Please cancel or resolve them first.',
            ]);
        }

        if (Booking::where('recurring_slot_id', $slot->id)->exists()) {
            throw ValidationException::withMessages([
                'error' => 'This slot has booking history. Please deactivate it instead of deleting.',
            ]);
        }

        $slot->delete();

        return redirect()
            ->route('admin.slots.index')
            ->with('success', 'Slot permanently deleted.');
    }

    /* ─────────────── Helpers ─────────────── */

    /**
     * ⚡ DB-তেই overlap filter — সব slot লোড করে লুপ করে না
     */
    private function hasOverlap(string $start, string $end, ?int $ignoreId = null): bool
    {
        $startMin = $this->toMinutes($start);
        $endMin   = $this->toMinutes($end);

        // cross-over (যেমন 23:00 → 00:00) হলে end পরদিন
        $crossOver = $endMin <= $startMin;
        if ($crossOver) $endMin += 1440;

        $query = RecurringSlot::where('is_active', true)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId));

        if (! $crossOver) {
            // Normal: existing.start < newEnd AND existing.end > newStart
            return $query
                ->where('start_time', '<', $end)
                ->where('end_time',   '>', $start)
                ->exists();
        }

        // Cross-over slot:
        //   a) existing যেটা নতুন slot-এর start-এর আগে শুরু, পরে শেষ (যেমন 22:00–23:30)
        //   b) existing cross-over যেটা নতুন slot-এর start-এর পরে শুরু (23:30–00:30)
        //   c) existing যেটা নতুন slot-এর end (00:00) থেকে শুরু (00:00–01:00) → overlap
        return $query
            ->where(function ($q) use ($start, $end) {
                // a) start এর ভেতরে existing শেষ
                $q->where('start_time', '<', $start)
                  ->where('end_time',   '>', $start);
            })
            ->orWhere(function ($q) use ($start) {
                // b/c) start এর পরে existing শুরু (cross-over বা early morning)
                $q->where('start_time', '>=', $start);
            })
            ->where('is_active', true)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();
    }

    private function toMinutes(string $time): int
    {
        [$h, $m] = array_map('intval', explode(':', $time));
        return $h * 60 + $m;
    }

    private function normEnd(string $start, string $end): int
    {
        $s = $this->toMinutes($start);
        $e = $this->toMinutes($end);
        return $e <= $s ? $e + 1440 : $e;
    }
}