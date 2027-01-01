<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Storage;

/**
 * Browser icon ar share chobi banay (storage/brand/{chobir hash}-{name}.png).
 * Icon: Settings er "Browser icon", na thakle logo theke. Share chobi shob somoy logo theke.
 * Chobi muchle ei file gulo o muche jay (ImageStore::delete), tai purono ta kothao thake na.
 */
class BrandIcons
{
    /** name => [width, height, shada background] */
    public const FILES = [
        '16' => [16, 16, false], '32' => [32, 32, false], '48' => [48, 48, false], '96' => [96, 96, false], '192' => [192, 192, false], '512' => [512, 512, false],
        'apple' => [180, 180, true], 'share' => [1200, 630, true],
    ];

    /** Kon chobi theke banabe */
    private static function source(string $name): string
    {
        $s = Setting::allCached();

        return (string) (($name !== 'share' ? ($s['browser_icon'] ?? '') : '') ?: ($s['logo'] ?? ''));
    }

    public static function path(string $logo, string $name): string
    {
        return 'brand/' . md5($logo) . "-{$name}.png";
    }

    /** Banano thakle static file (PHP lage na), na hole route ta ekbar baniye nebe */
    public static function url(string $name): string
    {
        $logo = self::source($name);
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
        $logo = self::source($name);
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
        // alada icon dile puro jayga bhore, jate chhoto tab eo boro dekhay
        $pad = (int) round(min($w, $h) * ($white ? 0.1 : ($logo === (Setting::allCached()['browser_icon'] ?? '') ? 0 : 0.06)));
        $scale = min(($w - 2 * $pad) / imagesx($img), ($h - 2 * $pad) / imagesy($img));
        $nw = max(1, (int) round(imagesx($img) * $scale));
        $nh = max(1, (int) round(imagesy($img) * $scale));

        $out = imagecreatetruecolor($w, $h);
        imagealphablending($out, false);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, $white ? 255 : 0, $white ? 255 : 0, $white ? 255 : 0, $white ? 0 : 127));
        imagealphablending($out, true);
        imagecopyresampled($out, $img, intdiv($w - $nw, 2), intdiv($h - $nh, 2), 0, 0, $nw, $nh, imagesx($img), imagesy($img));
        if ($w <= 48) {
            self::sharpen($out);
        }
        imagesavealpha($out, true);

        ob_start();
        imagepng($out, null, 7);
        $png = ob_get_clean();
        $disk->put($path, $png);

        return $png;
    }

    /** Chhoto icon jhapsha na hoy: pasher pixel er cheye tofat barai; shochchho kinara ager moto thake */
    private static function sharpen(\GdImage $img): void
    {
        [$w, $h, $px] = [imagesx($img), imagesy($img), []];
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $px[$y][$x] = imagecolorat($img, $x, $y);
            }
        }
        imagealphablending($img, false);
        foreach ($px as $y => $row) {
            foreach ($row as $x => $p) {
                $near = array_filter([$px[$y][$x - 1] ?? null, $px[$y][$x + 1] ?? null, $px[$y - 1][$x] ?? null, $px[$y + 1][$x] ?? null], fn ($q) => $q !== null && ($q >> 24) < 40);
                if (($p >> 24) >= 40 || ! $near) {
                    continue;
                }
                $new = $p & 0x7F000000;
                foreach ([16, 8, 0] as $s) {
                    $v = ($p >> $s) & 255;
                    $avg = array_sum(array_map(fn ($q) => ($q >> $s) & 255, $near)) / count($near);
                    $new |= (int) max(0, min(255, round($v + 0.6 * ($v - $avg)))) << $s;
                }
                imagesetpixel($img, $x, $y, $new);
            }
        }
    }

    /** Ei chobi theke banano shob file */
    public static function files(string $logo): array
    {
        return array_map(fn ($n) => self::path($logo, (string) $n), array_keys(self::FILES));
    }
}
