<?php

namespace App\Support;

/** Website er accent rong. Shob gulor upor shada lekha porar moto gaarho (contrast 4.5+). RGB: [main, hover, light bg e lekha, dark bg e lekha] */
class Theme
{
    public const COLORS = [
        'red' => ['159 29 45', '179 36 58', '140 24 40', '232 149 157'],
        'blue' => ['29 78 216', '37 99 235', '30 64 175', '147 197 253'],
        'green' => ['21 128 61', '22 101 52', '22 101 52', '134 239 172'],
        'orange' => ['194 65 12', '154 52 18', '154 52 18', '253 186 116'],
        'purple' => ['126 34 206', '147 51 234', '107 33 168', '216 180 254'],
        'teal' => ['15 118 110', '17 94 89', '17 94 89', '94 234 212'],
        'pink' => ['190 24 93', '157 23 77', '157 23 77', '249 168 212'],
    ];

    public static function css(?string $name): string
    {
        [$main, $hover, $text, $light] = self::COLORS[$name] ?? self::COLORS['red'];

        return ":root{--brand:$main;--brand-hover:$hover;--brand-text:$text;--brand-light:$light}";
    }
}
