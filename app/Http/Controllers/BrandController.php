<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use Illuminate\Support\Facades\Storage;

/**
 * Google / browser er jonno brand file: logo theke square PNG icon, robots.txt, sitemap.xml
 */
class BrandController extends Controller
{
    /** Ekhonkar logo theke icon / share chobi. favicon.ico er moto version chara link e cache kom somoy */
    public function icon(string $name)
    {
        $png = \App\Services\BrandIcons::get($name);
        if ($png === null) {
            return redirect('/icons/icon-192.png');
        }

        return response($png, 200, [
            'Content-Type'  => 'image/png',
            'Cache-Control' => 'public, max-age=' . (request()->has('v') ? 604800 : 3600),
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
