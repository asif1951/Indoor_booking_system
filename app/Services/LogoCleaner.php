<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;

/**
 * Logo er solid KALO background (jemon AI/PNG export) transparent kore dey,
 * jate light ar dark duto navbar e logo clean dekhay.
 *
 * Shudhu tokhon kaj kore jokhon chobir char kon-i prai kalo. Na hole original e return kore.
 * Kalo background chobir border theke "flood fill" kore muchhe — chobir bhitorer kalo ongsho (jemon boll er pentagon) thake.
 */
class LogoCleaner
{
    private const MAX_SIDE = 480;   // processing size (fast + low memory)
    private const BG_MAX   = 38;    // eta ba tar kom max(R,G,B) = background
    private const EDGE_MAX = 120;   // edge e ei porjonto soft alpha

    public static function clean(UploadedFile $file): UploadedFile
    {
        try {
            @ini_set('memory_limit', '768M');
            @set_time_limit(60);

            $path = $file->getRealPath();
            $info = @getimagesize($path);
            if (! $info) {
                return $file;
            }

            $src = match ($info['mime']) {
                'image/png'  => @imagecreatefrompng($path),
                'image/jpeg' => @imagecreatefromjpeg($path),
                'image/webp' => @imagecreatefromwebp($path),
                default      => false,
            };
            if (! $src) {
                return $file;
            }

            $w = imagesx($src);
            $h = imagesy($src);
            imagepalettetotruecolor($src);

            // 4 kon-i agei transparent hole korar kichu nai (fast)
            $clearCorners = 0;
            foreach ([[0, 0], [$w - 1, 0], [0, $h - 1], [$w - 1, $h - 1]] as [$cx, $cy]) {
                $clearCorners += ((imagecolorat($src, $cx, $cy) >> 24) & 0x7F) > 100 ? 1 : 0;
            }
            if ($clearCorners === 4) {
                return $file;
            }

            if (max($w, $h) > self::MAX_SIDE) {
                $scaled = imagescale($src, $w >= $h ? self::MAX_SIDE : (int) round($w * self::MAX_SIDE / $h));
                if ($scaled) {
                    imagedestroy($src);
                    $src = $scaled;
                    $w = imagesx($src);
                    $h = imagesy($src);
                }
            }

            $isBg = static function (int $rgba): bool {
                $a = ($rgba >> 24) & 0x7F;
                if ($a > 100) {
                    return true; // already transparent
                }

                return max(($rgba >> 16) & 255, ($rgba >> 8) & 255, $rgba & 255) <= self::BG_MAX;
            };

            // 4 kon-i background na hole chhere dao (transparent/coloured logo)
            foreach ([[0, 0], [$w - 1, 0], [0, $h - 1], [$w - 1, $h - 1]] as [$cx, $cy]) {
                if (! $isBg(imagecolorat($src, $cx, $cy))) {
                    return $file;
                }
            }

            // flood fill from the border
            $bg = new \SplFixedArray($w * $h);
            $stack = [];
            $push = function (int $x, int $y) use (&$stack, $bg, $w, $h, $src, $isBg) {
                if ($x < 0 || $y < 0 || $x >= $w || $y >= $h) {
                    return;
                }
                $i = $y * $w + $x;
                if ($bg[$i] !== null || ! $isBg(imagecolorat($src, $x, $y))) {
                    return;
                }
                $bg[$i] = true;
                $stack[] = $i;
            };
            for ($x = 0; $x < $w; $x++) {
                $push($x, 0);
                $push($x, $h - 1);
            }
            for ($y = 0; $y < $h; $y++) {
                $push(0, $y);
                $push($w - 1, $y);
            }
            while ($stack) {
                $i = array_pop($stack);
                $x = $i % $w;
                $y = intdiv($i, $w);
                $push($x + 1, $y);
                $push($x - 1, $y);
                $push($x, $y + 1);
                $push($x, $y - 1);
            }

            $out = imagecreatetruecolor($w, $h);
            imagealphablending($out, false);
            imagesavealpha($out, true);
            $clear = imagecolorallocatealpha($out, 0, 0, 0, 127);
            imagefill($out, 0, 0, $clear);

            // dui pass: background er pashe 2px edge soft + dark fringe (kalo ring) shoriye dao
            $edge = static function (int $x, int $y) use ($bg, $w, $h): bool {
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $nx = $x + $dx;
                        $ny = $y + $dy;
                        if ($nx >= 0 && $ny >= 0 && $nx < $w && $ny < $h && $bg[$ny * $w + $nx] === true) {
                            return true;
                        }
                    }
                }

                return false;
            };

            for ($y = 0; $y < $h; $y++) {
                for ($x = 0; $x < $w; $x++) {
                    if ($bg[$y * $w + $x] === true) {
                        continue;
                    }
                    $c = imagecolorat($src, $x, $y);
                    $r = ($c >> 16) & 255;
                    $g = ($c >> 8) & 255;
                    $b = $c & 255;
                    $m = max($r, $g, $b);

                    if ($m < self::EDGE_MAX && $edge($x, $y)) {
                        $a = max(0.0, min(1.0, ($m - self::BG_MAX) / (self::EDGE_MAX - self::BG_MAX)));
                        if ($a <= 0.02) {
                            continue;
                        }
                        $r = (int) min(255, round($r / $a));
                        $g = (int) min(255, round($g / $a));
                        $b = (int) min(255, round($b / $a));
                        $alpha = 127 - (int) round(127 * $a);
                    } else {
                        $alpha = 0;
                    }

                    imagesetpixel($out, $x, $y, imagecolorallocatealpha($out, $r, $g, $b, $alpha));
                }
            }

            $tmp = tempnam(sys_get_temp_dir(), 'logo');
            imagepng($out, $tmp, 1);
            imagedestroy($src);
            imagedestroy($out);

            return new UploadedFile($tmp, 'logo.png', 'image/png', null, true);
        } catch (\Throwable $e) {
            return $file;
        }
    }
}
