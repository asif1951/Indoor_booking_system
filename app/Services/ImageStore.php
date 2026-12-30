<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;

/**
 * Admin / customer upload kora chobi (MB) -> WebP (KB) te compress kore storage e rakhe.
 * Purono file delete korar kaj-o ekhane (storage + database e jate fele rakha file na thake).
 */
class ImageStore
{
    /**
     * @param  int  $maxWidth   boro chobi ei width e chhoto hobe
     * @param  int  $maxKb      target size (KB) — beshi hole quality / size aro kombe
     * @return string           storage path (public disk), e.g. gallery/abc.webp
     */
    public static function store(UploadedFile $file, string $dir, int $maxWidth = 1600, int $maxKb = 300, int $quality = 82): string
    {
        $dir  = \App\Support\Tenancy::dir($dir);
        $path = $dir . '/' . Str::random(24) . '.webp';

        try {
            @ini_set('memory_limit', '768M');
            @set_time_limit(60);

            $image = (new ImageManager(new Driver()))->read($file); // EXIF rotation auto thik hoy
            $image->scaleDown(width: $maxWidth);

            $q = $quality;
            $encoded = (string) $image->toWebp(quality: $q);

            // target KB er cheye boro hole quality kombao, tarpor size
            for ($i = 0; $i < 6 && strlen($encoded) > $maxKb * 1024; $i++) {
                if ($q > 55) {
                    $q -= 8;
                } else {
                    $image->scaleDown(width: max(480, (int) ($image->width() * 0.85)));
                }
                $encoded = (string) $image->toWebp(quality: $q);
            }

            Storage::disk('public')->put($path, $encoded);

            return $path;
        } catch (\Throwable $e) {
            // compress na hole (jemon odhorjo format) — original e save, kintu upload bondho hobe na
            Log::warning('Image compress failed, storing original: ' . $e->getMessage());

            return $file->store($dir, 'public');
        }
    }

    /**
     * Already-stored chobi theke chhoto thumbnail (WebP, ~30-60KB) — grid e fast load er jonno.
     * Fail hole null (caller boro chobi-i dekhabe).
     */
    public static function thumb(string $storedPath, int $width = 640, int $quality = 72): ?string
    {
        try {
            $disk = Storage::disk('public');
            if (! $disk->exists($storedPath)) {
                return null;
            }
            @ini_set('memory_limit', '768M');
            $image = (new ImageManager(new Driver()))->read($disk->get($storedPath));
            $image->scaleDown(width: $width);
            $thumb = dirname($storedPath) . '/t_' . Str::random(24) . '.webp';
            $disk->put($thumb, (string) $image->toWebp(quality: $quality));

            return $thumb;
        } catch (\Throwable $e) {
            Log::warning('Thumbnail failed: ' . $e->getMessage());

            return null;
        }
    }

    /** Storage theke file muche felo (khali / nei hole kichu kore na). */
    public static function delete(?string $path): void
    {
        if ($path && ! str_starts_with($path, 'http')) {
            // chobi + logo hole tar theke banano icon gulo o
            Storage::disk('public')->delete([$path, ...BrandIcons::files($path)]);
        }
    }
}
