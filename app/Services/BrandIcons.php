<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Storage;

/**
 * Client er ekhonkar logo theke browser icon ar share chobi banay (storage/brand/{logo hash}-{name}.png).
 * Logo muchle ei file gulo o muche jay (ImageStore::delete), tai purono logo kothao thake na.
 */
class BrandIcons
{
    /** name => [width, height, shada background] */
    public const FILES = [
        '48' => [48, 48, false], '96' => [96, 96, false], '192' => [192, 192, false], '512' => [512, 512, false],
        'apple' => [180, 180, true], 'share' => [1200, 630, true],
    ];

    public static function path(string $logo, string $name): string
    {
        return 'brand/' . md5($logo) . "-{$name}.png";
    }

    /** Banano thakle static file (PHP lage na), na hole route ta ekbar baniye nebe */
    public static function url(string $name): string
    {
        $logo = (string) (Setting::allCached()['logo'] ?? '');
        if ($logo === '') {
            return url('/icons/icon-192.png');
        }
        $path = self::path($logo, $name);

        return Storage::disk('public')->exists($path)
            ? url('/storage/' . $path)
            : url("/brand/icon/{$name}.png") . '?v=' . substr(md5($logo), 0, 8);
    }

    /** PNG, ba logo na thakle null */
    public static function get(string $name): ?string
    {
        $logo = (string) (Setting::allCached()['logo'] ?? '');
        $disk = Storage::disk('public');
        if ($logo === '' || ! isset(self::FILES[$name]) || ! $disk->exists($logo)) {
            return null;
        }

        $path = self::path($logo, $name);
        if ($disk->exists($path)) {
            return $disk->get($path);
        }

        $img = @imagecreatefromstring($disk->get($logo));
        if (! $img) {
            return null;
        }
        [$w, $h, $white] = self::FILES[$name];
        $pad = (int) round(min($w, $h) * ($white ? 0.1 : 0.06));
        $scale = min(($w - 2 * $pad) / imagesx($img), ($h - 2 * $pad) / imagesy($img));
        $nw = max(1, (int) round(imagesx($img) * $scale));
        $nh = max(1, (int) round(imagesy($img) * $scale));

        $out = imagecreatetruecolor($w, $h);
        imagealphablending($out, false);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, $white ? 255 : 0, $white ? 255 : 0, $white ? 255 : 0, $white ? 0 : 127));
        imagealphablending($out, true);
        imagecopyresampled($out, $img, intdiv($w - $nw, 2), intdiv($h - $nh, 2), 0, 0, $nw, $nh, imagesx($img), imagesy($img));
        imagesavealpha($out, true);

        ob_start();
        imagepng($out, null, 7);
        $png = ob_get_clean();
        $disk->put($path, $png);

        return $png;
    }

    /** Ei logo theke banano shob file */
    public static function files(string $logo): array
    {
        return array_map(fn ($n) => self::path($logo, (string) $n), array_keys(self::FILES));
    }
}
