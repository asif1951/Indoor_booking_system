<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use Illuminate\Support\Facades\Storage;

/**
 * Google / browser er jonno brand file: logo theke square PNG icon, robots.txt, sitemap.xml
 */
class BrandController extends Controller
{
    private const SIZES = [48, 96, 192, 512];

    /** Backend logo theke square transparent PNG (cache kora). */
    public function icon(int $size)
    {
        abort_unless(in_array($size, self::SIZES, true), 404);

        $logo = Setting::allCached()['logo'] ?? '';
        $disk = Storage::disk('public');
        if (! $logo || ! $disk->exists($logo)) {
            return redirect('/icons/icon-192.png');
        }

        $cache = 'brand/' . md5($logo) . "-{$size}.png";
        if (! $disk->exists($cache)) {
            $img = @imagecreatefromstring($disk->get($logo));
            if (! $img) {
                return redirect('/icons/icon-192.png');
            }
            $w = imagesx($img);
            $h = imagesy($img);
            $pad = (int) round($size * 0.06);
            $box = $size - 2 * $pad;
            $scale = min($box / $w, $box / $h);
            $nw = max(1, (int) round($w * $scale));
            $nh = max(1, (int) round($h * $scale));

            $out = imagecreatetruecolor($size, $size);
            imagealphablending($out, false);
            imagesavealpha($out, true);
            imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
            imagealphablending($out, true);
            imagecopyresampled($out, $img, intdiv($size - $nw, 2), intdiv($size - $nh, 2), 0, 0, $nw, $nh, $w, $h);
            imagesavealpha($out, true);

            ob_start();
            imagepng($out, null, 7);
            $disk->put($cache, ob_get_clean());
            imagedestroy($img);
            imagedestroy($out);
        }

        return response($disk->get($cache), 200, [
            'Content-Type'  => 'image/png',
            'Cache-Control' => 'public, max-age=604800',
        ]);
    }

    public function robots()
    {
        $txt = "User-agent: *\nAllow: /\nDisallow: /admin\nDisallow: /booking/\nDisallow: /voucher\n\nSitemap: " . url('/sitemap.xml') . "\n";

        return response($txt, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function sitemap()
    {
        $urls = [[route('home'), '1.0'], [route('about'), '0.7'], [route('gallery'), '0.6'], [route('contact'), '0.7']];
        if (! \App\Support\Tenancy::can('gallery')) {
            $urls = array_values(array_filter($urls, fn ($u) => $u[0] !== route('gallery')));
        }
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($urls as [$u, $p]) {
            $xml .= "  <url><loc>" . e($u) . "</loc><changefreq>weekly</changefreq><priority>{$p}</priority></url>\n";
        }
        $xml .= '</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
