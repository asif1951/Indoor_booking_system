<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Ekta brand rong theke puro site er shob shade (50 - 950).
 * Protita shade er ujjolota (OKLCH) fixed: admin jei rong-i din, shada lekha brand-600+ er upor pora jay.
 */
class Theme
{
    public const DEFAULT = 'blue';

    /** Ready rong; 'blue' = navbar / SoftNiiq er rong */
    public const COLORS = [
        'blue' => '#0b6bf0', 'indigo' => '#4f46e5', 'purple' => '#7e22ce', 'pink' => '#be185d',
        'red' => '#b91c1c', 'orange' => '#c2410c', 'green' => '#15803d', 'teal' => '#0f766e',
    ];

    /** shade => [ujjolota, rong er jor (0 - 1)] */
    private const STEPS = [
        50 => [0.970, 0.06], 100 => [0.932, 0.14], 200 => [0.882, 0.25], 300 => [0.809, 0.44], 400 => [0.707, 0.69], 500 => [0.623, 0.9],
        600 => [0.540, 1.0], 700 => [0.475, 0.98], 800 => [0.410, 0.82], 900 => [0.355, 0.62], 950 => [0.255, 0.42],
    ];

    public static function valid(?string $color): bool
    {
        return isset(self::COLORS[$color]) || preg_match('/^#[0-9a-f]{6}$/i', (string) $color) === 1;
    }

    /** Ei client er rong; plan e "Own colors" na thakle default */
    public static function current(): string
    {
        $color = Tenancy::can('theme') ? (Setting::allCached()['theme_color'] ?? null) : null;

        return self::valid($color) ? $color : self::DEFAULT;
    }

    public static function css(?string $color = null): string
    {
        $s = self::scale($color);
        $css = '';
        foreach ($s as $step => $rgb) {
            $css .= "--b$step:$rgb;";
        }

        return ":root{{$css}--brand:$s[600];--brand-hover:$s[700];--brand-text:$s[700];--brand-light:$s[300]}";
    }

    /** @return array<int,string> shade => "r g b" */
    public static function scale(?string $color = null): array
    {
        $hex = self::COLORS[$color] ?? (self::valid($color) ? $color : self::COLORS[self::DEFAULT]);
        [$chroma, $hue] = self::chromaHue($hex);

        $out = [];
        foreach (self::STEPS as $step => [$l, $power]) {
            $c = min($chroma, 0.25) * $power;
            // screen e dekhano jay emon rong na howa porjonto jor komai
            while (($rgb = self::rgb($l, $c, $hue)) === null) {
                $c = max(0, $c - 0.004);
            }
            $out[$step] = implode(' ', $rgb);
        }

        return $out;
    }

    /** @return array{float,float} */
    private static function chromaHue(string $hex): array
    {
        [$r, $g, $b] = array_map(function ($v) {
            $v = hexdec($v) / 255;

            return $v <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($hex, 1), 2));

        $l = (0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b) ** (1 / 3);
        $m = (0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b) ** (1 / 3);
        $s = (0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b) ** (1 / 3);
        $a = 1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s;
        $b2 = 0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s;

        return [hypot($a, $b2), atan2($b2, $a)];
    }

    /** OKLCH -> sRGB; screen er baire hole null */
    private static function rgb(float $l, float $c, float $h): ?array
    {
        $a = $c * cos($h);
        $b = $c * sin($h);
        $x = ($l + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
        $y = ($l - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
        $z = ($l - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;

        $out = [];
        foreach ([
            4.0767416621 * $x - 3.3077115913 * $y + 0.2309699292 * $z,
            -1.2684380046 * $x + 2.6097574011 * $y - 0.3413193965 * $z,
            -0.0041960863 * $x - 0.7034186147 * $y + 1.7076147010 * $z,
        ] as $v) {
            if (($v < -0.0005 || $v > 1.0005) && $c > 0) {
                return null;
            }
            $v = min(1, max(0, $v));
            $out[] = (int) round(255 * ($v <= 0.0031308 ? 12.92 * $v : 1.055 * $v ** (1 / 2.4) - 0.055));
        }

        return $out;
    }
}
