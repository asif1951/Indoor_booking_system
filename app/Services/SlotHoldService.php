<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\ClosedDate;
use App\Models\RecurringSlot;
use Carbon\Carbon;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

class SlotHoldService
{
    /** Heartbeat na ashle koyta second hold thakbe */
    public const HOLD_SECONDS = 300;   // 5 minute

    /** Ekta hold maximum koto second cholte pare (renew hole o) */
    public const MAX_SECONDS = 1200;   // 20 minute

    private function key(string $date): string
    {
        return 'slot_holds:' . $date;
    }

    private function lockKey(string $date): string
    {
        return 'slot_holds_lock:' . $date;
    }

    private function toMin($time): int
    {
        $parts = explode(':', substr((string) $time, 0, 5));
        return ((int) ($parts[0] ?? 0)) * 60 + (int) ($parts[1] ?? 0);
    }

    private function endMin($start, $end): int
    {
        $s = $this->toMin($start);
        $e = $this->toMin($end);
        return $e <= $s ? 1440 : $e;
    }

    /** Expire hoye jawa hold bad diye ei date er shob hold */
    private function load(string $date): array
    {
        $now = time();
        $all = Cache::get(\App\Support\Tenancy::key($this->key($date)), []);

        return array_filter(
            is_array($all) ? $all : [],
            fn ($h) => ($h['expires'] ?? 0) > $now
        );
    }

    private function save(string $date, array $all): void
    {
        if (empty($all)) {
            Cache::forget(\App\Support\Tenancy::key($this->key($date)));
            return;
        }
        Cache::put(\App\Support\Tenancy::key($this->key($date)), $all, now()->addHour());
    }

    private function overlap(array $hold, int $ground, int $start, int $end): bool
    {
        return (int) $hold['ground'] === $ground
            && $start < (int) $hold['end']
            && $end > (int) $hold['start'];
    }

    private function fail(string $message): array
    {
        return ['ok' => false, 'message' => $message];
    }

    /**
     * Ei token er jonno slot gulo hold koro (ager hold thakle replace / renew hoy).
     */
    public function hold(string $date, string $token, array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));

        if (! $ids || count($ids) > 48) {
            return $this->fail('Please select a slot.');
        }

        $slots = RecurringSlot::whereIn('id', $ids)
            ->get(['id', 'ground_id', 'start_time', 'end_time', 'is_active']);

        if ($slots->count() !== count($ids)) {
            return $this->fail('Selected slot was not found.');
        }

        if (
            $slots->contains(fn ($s) => ! $s->is_active)
            || RecurringSlot::whereIn('id', $ids)->onActiveGround()->count() !== count($ids)
        ) {
            return $this->fail('This slot is not available for booking right now.');
        }

        if ($slots->pluck('ground_id')->map(fn ($g) => (int) $g)->unique()->count() > 1) {
            return $this->fail('You can only book slots from one ground at a time.');
        }

        if (ClosedDate::isClosedFor($date, $slots->first()->ground_id, $slots)) {
            return $this->fail('Booking is closed on this date.');
        }

        $now     = Carbon::now('Asia/Dhaka');
        $today   = $now->toDateString();
        $nowMin  = ((int) $now->format('G')) * 60 + (int) $now->format('i');

        if ($date < $today) {
            return $this->fail('This date has already passed.');
        }

        if ($date === $today) {
            foreach ($slots as $s) {
                if ($this->toMin($s->start_time) <= $nowMin) {
                    return $this->fail('The time for this slot has already passed. Please pick a later slot.');
                }
            }
        }

        $groundId = $slots->first()->ground_id;
        $ground   = (int) $groundId;
        $start    = $slots->min(fn ($s) => $this->toMin($s->start_time));
        $end      = $slots->max(fn ($s) => $this->endMin($s->start_time, $s->end_time));

        // Already booked kina (same ground er overlapping slot soho)
        $overlapIds = RecurringSlot::query()
            ->when(
                $groundId,
                fn ($q) => $q->where('ground_id', $groundId),
                fn ($q) => $q->whereNull('ground_id')
            )
            ->get(['id', 'start_time', 'end_time'])
            ->filter(function ($o) use ($start, $end) {
                $os = $this->toMin($o->start_time);
                $oe = $this->endMin($o->start_time, $o->end_time);
                return $os < $end && $oe > $start;
            })
            ->pluck('id')
            ->all();

        if (
            Booking::whereIn('recurring_slot_id', $overlapIds)
                ->where('booking_date', $date)
                ->whereIn('status', ['pending', 'confirmed'])
                ->exists()
        ) {
            return $this->fail('This slot has just been booked by someone else. Please pick another time.');
        }

        try {
            return Cache::lock(\App\Support\Tenancy::key($this->lockKey($date)), 5)->block(3, function () use ($date, $token, $ground, $start, $end, $ids) {
                $all  = $this->load($date);
                $time = time();

                foreach ($all as $t => $h) {
                    if ((string) $t === $token) {
                        continue;
                    }
                    if ($this->overlap($h, $ground, $start, $end)) {
                        return $this->fail('Someone else is booking this slot right now. Please pick another time or try again in a few minutes.');
                    }
                }

                $mine    = $all[$token] ?? null;
                $created = (int) ($mine['created'] ?? $time);

                if ($mine && ($time - $created) > self::MAX_SECONDS) {
                    unset($all[$token]);
                    $this->save($date, $all);
                    return $this->fail('Your reserved time has run out. Please pick the slot again.');
                }

                $all[$token] = [
                    'ids'     => $ids,
                    'ground'  => $ground,
                    'start'   => $start,
                    'end'     => $end,
                    'created' => $created,
                    'expires' => $time + self::HOLD_SECONDS,
                ];

                $this->save($date, $all);

                return ['ok' => true, 'message' => ''];
            });
        } catch (LockTimeoutException $e) {
            return $this->fail('Server is busy. Please try again.');
        }
    }

    /**
     * Ei token er hold muche felo (slot abar available hoye jabe).
     */
    public function release(string $date, string $token): void
    {
        try {
            Cache::lock(\App\Support\Tenancy::key($this->lockKey($date)), 5)->block(3, function () use ($date, $token) {
                $all = $this->load($date);
                if (isset($all[$token])) {
                    unset($all[$token]);
                }
                $this->save($date, $all);
            });
        } catch (LockTimeoutException $e) {
            // expire hoye jabe nijei
        }
    }

    /**
     * Ei token chhara onno sobar hold (slot list e "On hold" dekhanor jonno).
     */
    public function othersHolds(string $date, ?string $token = null): array
    {
        $all = $this->load($date);

        if ($token !== null && $token !== '') {
            unset($all[$token]);
        }

        return array_values($all);
    }

    /**
     * Ei slot gulo kono onno token er hold e ache kina.
     */
    public function isHeldByOther(string $date, array $ids, ?string $token = null): bool
    {
        $holds = $this->othersHolds($date, $token);
        if (! $holds) {
            return false;
        }

        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (! $ids) {
            return false;
        }

        $slots = RecurringSlot::whereIn('id', $ids)->get(['id', 'ground_id', 'start_time', 'end_time']);

        foreach ($slots as $s) {
            $ground = (int) $s->ground_id;
            $ss     = $this->toMin($s->start_time);
            $se     = $this->endMin($s->start_time, $s->end_time);

            foreach ($holds as $h) {
                if ($this->overlap($h, $ground, $ss, $se)) {
                    return true;
                }
            }
        }

        return false;
    }
}