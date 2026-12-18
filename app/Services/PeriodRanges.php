<?php

namespace App\Services;

use Carbon\Carbon;

/**
 * Admin income/expense "quick totals" er date range gulo (Today / This Week / This Month / Picked date).
 * Sob hisab backend e hoy (ekta query te conditional SUM).
 */
class PeriodRanges
{
    /** @return array<string, array{0:string,1:string}> */
    public static function make(?string $day): array
    {
        $now = Carbon::now();
        try {
            $d = $day && preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) ? Carbon::createFromFormat('Y-m-d', $day) : $now->copy();
        } catch (\Throwable $e) {
            $d = $now->copy();
        }

        return [
            'today' => [$now->toDateString(), $now->toDateString()],
            'week'  => [$now->copy()->startOfWeek()->toDateString(), $now->copy()->endOfWeek()->toDateString()],
            'month' => [$now->copy()->startOfMonth()->toDateString(), $now->copy()->endOfMonth()->toDateString()],
            'day'   => [$d->toDateString(), $d->toDateString()],
        ];
    }

    /**
     * Ekta table theke sob range er total+count ek query te ber kore.
     *
     * @param  \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder  $query
     */
    public static function totals($query, string $dateCol, string $amountCol, array $ranges): array
    {
        $select = [];
        $bind = [];
        foreach ($ranges as $k => [$from, $to]) {
            $select[] = "COALESCE(SUM(CASE WHEN DATE($dateCol) BETWEEN ? AND ? THEN $amountCol ELSE 0 END),0) AS {$k}_t";
            $select[] = "COALESCE(SUM(CASE WHEN DATE($dateCol) BETWEEN ? AND ? THEN 1 ELSE 0 END),0) AS {$k}_c";
            array_push($bind, $from, $to, $from, $to);
        }
        $min = min(array_column($ranges, 0));
        $max = max(array_column($ranges, 1));

        $row = $query->whereBetween($dateCol, [$min, $max])->selectRaw(implode(',', $select), $bind)->first();

        $out = [];
        foreach ($ranges as $k => [$from, $to]) {
            $out[$k] = ['total' => (float) ($row->{$k . '_t'} ?? 0), 'count' => (int) ($row->{$k . '_c'} ?? 0)];
        }

        return $out;
    }
}
