<?php

namespace App\Services;

use App\Models\Setting;

/**
 * Booking er advance (agim) payment rule — admin backend theke set kore (percent ba fixed taka).
 * Customer kom pay korte parbe na (required), kintu chaile beshi / pura taka dite pare.
 */
class AdvancePayment
{
    /** @return array{mode:string,value:float} */
    public static function rule(): array
    {
        $s    = Setting::allCached();
        $mode = ($s['advance_mode'] ?? 'percent') === 'fixed' ? 'fixed' : 'percent';
        $val  = (float) ($s['advance_value'] ?? 100);

        return ['mode' => $mode, 'value' => $mode === 'percent' ? min(100, max(0, $val)) : max(0, $val)];
    }

    /**
     * $total er jonno minimum koto pay korte hobe.
     * Fixed taka = PROTI GHONTAY (1h = 100, 2h = 200 ...), tai $hours lage.
     */
    public static function required(float $total, ?array $rule = null, float $hours = 1): float
    {
        $rule ??= self::rule();
        $need = $rule['mode'] === 'percent'
            ? ceil($total * $rule['value'] / 100)
            : ceil($rule['value'] * max(0, $hours));

        return round(min($total, max(0, $need)), 2);
    }

    /**
     * Pay kora taka row gulor moddhe price onupate bhag kore. Prottek row <= tar price.
     *
     * @param  float[]  $prices
     * @return float[]
     */
    public static function split(float $paid, array $prices): array
    {
        $total = array_sum($prices);
        $paid  = max(0, min($paid, $total));
        $out   = [];
        $left  = $paid;
        $n     = count($prices);
        foreach ($prices as $i => $p) {
            $share = ($i === $n - 1 || $total <= 0) ? $left : round($p / $total * $paid, 2);
            $share = max(0, min($share, $p, $left));
            $out[] = round($share, 2);
            $left  = round($left - $share, 2);
        }

        return $out;
    }
}
