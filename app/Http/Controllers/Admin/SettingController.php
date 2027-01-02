<?php

namespace App\Http\Controllers\Admin;

use App\Services\ImageStore;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;

class SettingController extends Controller
{
    private const RESERVED = [
        'site_name', 'hide_name', 'contact_phone', 'contact_phones', 'contact_email', 'address', 'map_embed',
        'working_hours', 'hours_mode', 'payment_methods', 'social_links', 'logo', 'browser_icon', 'hero_image',
        'mission', 'vision', 'about_image', 'featured_venue_image', 'default_players',
        'advance_mode', 'advance_value',
        'hero_badge', 'hero_title', 'hero_highlight', 'hero_lines', 'hero_text', 'theme_color',
    ];

    private const PLATFORMS = [
        'facebook', 'instagram', 'youtube', 'tiktok', 'whatsapp', 'x', 'linkedin', 'custom',
    ];

    /** @return string[] khali line bad diye */
    private static function heroLines(?string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $text)), fn ($l) => $l !== ''));
    }

    public function index()
    {
        return Inertia::render('Admin/Settings/Index', [
            'settings' => Setting::select('key', 'value')->get(),
            'gateways' => PaymentGatewayController::summary(),
            'siteName' => Setting::siteName(),
            'hero' => array_intersect_key(Setting::allCached(), Setting::HERO),
            'logoOnly' => Setting::allCached()['logo_only'],
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'site_name'                   => ['required', 'string', 'max:120'],
            'hide_name'                   => ['nullable', 'string', 'regex:/^(navbar|footer|reports)(,(navbar|footer|reports))*$/'],
            'default_players'             => ['nullable', 'string', 'max:30'],
            'hero_badge'                  => ['nullable', 'string', 'max:60'],
            'hero_title'                  => ['nullable', 'string', 'max:40'],
            'hero_highlight'              => ['nullable', 'string', 'max:40'],
            'hero_lines'                  => ['nullable', 'string', 'max:460', function ($a, $v, $fail) {
                $lines = self::heroLines($v);
                if (count($lines) > 5 || collect($lines)->contains(fn ($l) => mb_strlen($l) > 90)) {
                    $fail('Use up to 5 lines, 90 characters each.');
                }
            }],
            'hero_text'                   => ['nullable', 'string', 'max:310', fn ($a, $v, $fail) => count(self::heroLines($v)) <= 3 || $fail('Use up to 3 lines.')],
            'theme_color'                 => ['nullable', fn ($a, $v, $fail) => \App\Support\Theme::valid($v) || $fail('Choose a color from the list or pick your own.')],
            'contact_email'               => ['nullable', 'email', 'max:120'],
            'contact_phones'              => ['nullable', 'json'],
            'social_links'                => ['nullable', 'json'],
            'address'                     => ['nullable', 'string', 'max:500'],
            'mission'                     => ['nullable', 'string', 'max:2000'],
            'vision'                      => ['nullable', 'string', 'max:2000'],
            'map_embed'                   => ['nullable', 'string', 'max:1500'],
            'logo'                        => ['nullable', 'image', 'max:10240'],
            'browser_icon'                => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:10240', 'dimensions:min_width=32,min_height=32'],
            'hero_image'                  => ['nullable', 'image', 'max:10240'],
            'about_image'                 => ['nullable', 'image', 'max:10240'],
            'featured_venue_image'        => ['nullable', 'image', 'max:10240'],
            'remove_logo'                 => ['nullable', 'boolean'],
            'remove_browser_icon'         => ['nullable', 'boolean'],
            'remove_hero_image'           => ['nullable', 'boolean'],
            'remove_about_image'          => ['nullable', 'boolean'],
            'remove_featured_venue_image' => ['nullable', 'boolean'],
            'hours_mode'                  => ['nullable', 'in:same,custom'],
            'advance_mode'                => ['required', 'in:percent,fixed'],
            'advance_value'               => ['required', 'numeric', 'min:0', 'max:1000000'],
            'working_hours'               => ['nullable', 'json'],
            'payment_methods'             => ['nullable', 'json'],
            'payment_logos'               => ['nullable', 'array', 'max:20'],
            'payment_logos.*'             => ['file', 'max:1024'],
            'extra'                       => ['nullable', 'json'],
        ], [
            'browser_icon.dimensions' => 'The browser icon must be at least 32 x 32 pixels.',
            'site_name.required' => 'Enter the site name. It is used in page titles, Google and SMS.',
        ]);

        // ⚡ Ager value ekbar-e niye ashi; notun value gulo joma kore sheshe ek query te save hoy
        $current = Setting::pluck('value', 'key')->all();
        $values  = [];
        $trash   = [];   // purono chobi: DB save howar pore muchi
        $put = function (string $k, $v) use (&$values) {
            $values[$k] = (string) $v;
        };

        // Basic
        foreach (['site_name', 'contact_email', 'address', 'mission', 'vision'] as $k) {
            $put($k, $data[$k] ?? '');
        }

        // Logo r pashe nam kothay kothay lukano (form e na ashle ager ta thake)
        if (array_key_exists('hide_name', $data)) {
            $put('hide_name', $data['hide_name']);
        }

        // Homepage er lekha + rong (form e na ashle ager ta thake)
        foreach (['hero_badge', 'hero_title', 'hero_highlight', 'hero_text', 'theme_color'] as $k) {
            if (array_key_exists($k, $data) && ($k !== 'theme_color' || \App\Support\Tenancy::can('theme'))) {
                $put($k, $k === 'hero_text' ? implode("\n", self::heroLines($data[$k])) : trim((string) $data[$k]));
            }
        }

        // Type howa boro lekha; eta save hole purono 2 line er title ar lage na
        if (array_key_exists('hero_lines', $data)) {
            $put('hero_lines', implode("\n", self::heroLines($data['hero_lines'])));
            $put('hero_title', '');
            $put('hero_highlight', '');
        }

        // Players (default, jemon "5 v 5")
        $put('default_players', trim($data['default_players'] ?? ''));

        // Phones (max 5) + prothom number ta contact_phone hishebe (ager code-er sathe compatible)
        $phones = collect(json_decode($data['contact_phones'] ?? '[]', true) ?: [])
            ->map(fn ($p) => [
                'label'  => Str::limit(trim($p['label'] ?? ''), 30, ''),
                'number' => Str::limit(preg_replace('/[^0-9+\-\s()]/', '', $p['number'] ?? ''), 30, ''),
            ])
            ->filter(fn ($p) => $p['number'] !== '')
            ->take(5)
            ->values();
        $put('contact_phones', $phones->toJson());
        $put('contact_phone', $phones->first()['number'] ?? '');

        // Social links
        $socials = collect(json_decode($data['social_links'] ?? '[]', true) ?: [])
            ->map(function ($s) {
                $url = trim($s['url'] ?? '');
                return [
                    'id'       => (string) ($s['id'] ?? Str::random(7)),
                    'platform' => in_array($s['platform'] ?? '', self::PLATFORMS, true) ? $s['platform'] : 'custom',
                    'label'    => Str::limit(trim($s['label'] ?? ''), 40, ''),
                    'url'      => $url,
                ];
            })
            ->filter(fn ($s) => preg_match('#^https?://#i', $s['url']) && filter_var($s['url'], FILTER_VALIDATE_URL) && strlen($s['url']) <= 300)
            ->take(12)
            ->values();
        $put('social_links', $socials->toJson());

        // Map (shudhu Google Maps embed URL allow)
        $map = $data['map_embed'] ?? '';
        if ($map && (!preg_match('#^https://(www\.google\.com/maps|maps\.google\.com)/[^\s<>"\']*$#', $map))) {
            $map = '';
        }
        $put('map_embed', $map);

        // Images
        foreach ([
            'logo'                 => 'remove_logo',
            'browser_icon'         => 'remove_browser_icon',
            'hero_image'           => 'remove_hero_image',
            'about_image'          => 'remove_about_image',
            'featured_venue_image' => 'remove_featured_venue_image',
        ] as $key => $flag) {
            $old = $current[$key] ?? null;

            if ($request->hasFile($key)) {
                // notun chobi compress kore save
                [$w, $kb] = match ($key) {
                    'logo'       => [360, 30],
                    'browser_icon' => [512, 60],
                    'hero_image' => [1600, 130],
                    default      => [1100, 110],
                };
                $upload = $request->file($key);
                if ($key === 'logo') {
                    // solid kalo background thakle transparent kore dey (light + dark navbar e clean dekhabe)
                    $upload = \App\Services\LogoCleaner::clean($upload);
                }
                $put($key, ImageStore::store($upload, 'settings', $w, $kb));
                $trash[] = $old;
            } elseif ($request->boolean($flag) && $old) {
                $trash[] = $old;
                $put($key, '');
            }
        }

        // Working hours
        $time = fn ($t, $default) => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $t) ? $t : $default;

        $hours = collect(json_decode($data['working_hours'] ?? '[]', true) ?: [])
            ->map(fn ($h) => [
                'day'     => (string) ($h['day'] ?? ''),
                'label'   => (string) ($h['label'] ?? ''),
                'open'    => $time($h['open'] ?? '', '09:00'),
                'close'   => $time($h['close'] ?? '', '00:00'),
                'closed'  => (bool) ($h['closed'] ?? false),
                'all_day' => (bool) ($h['all_day'] ?? false),
            ])->values();
        $put('working_hours', $hours->toJson());
        $put('hours_mode', $data['hours_mode'] ?? 'same');

        // 💰 Advance payment rule (booking e minimum koto dite hobe)
        $advVal = (float) $data['advance_value'];
        if ($data['advance_mode'] === 'percent') {
            $advVal = min(100, $advVal);
        }
        $put('advance_mode', $data['advance_mode']);
        $put('advance_value', (string) $advVal);

        // Payment methods (optional logo: PNG / SVG / JPG / WEBP)
        $oldMethods = collect(json_decode((string) ($current['payment_methods'] ?? ''), true) ?: [])
            ->keyBy(fn ($m) => (string) ($m['id'] ?? ''));
        $logoFiles = (array) $request->file('payment_logos', []);

        $methods = collect(json_decode($data['payment_methods'] ?? '[]', true) ?: [])
            ->map(function ($m) use ($oldMethods, $logoFiles, &$trash) {
                $id  = (string) ($m['id'] ?? Str::random(7));
                $old = $oldMethods->get($id)['logo'] ?? '';   // client er pathano path bishwash kori na
                $logo = $old;

                if (! empty($logoFiles[$id])) {
                    $new = self::storePaymentLogo($logoFiles[$id]);
                    if ($new) {
                        $trash[] = $old;
                        $logo = $new;
                    }
                } elseif (! empty($m['remove_logo']) && $old) {
                    $trash[] = $old;
                    $logo = '';
                }

                $m['logo'] = $logo;
                return $m;
            })
            ->map(fn ($m) => [
                'id'           => (string) ($m['id'] ?? Str::random(7)),
                'provider'     => (string) ($m['provider'] ?? 'custom'),
                'name'         => Str::limit(trim($m['name'] ?? ''), 50, ''),
                'type'         => in_array($m['type'] ?? '', ['Personal', 'Agent', 'Merchant']) ? $m['type'] : 'Personal',
                'number'       => Str::limit(trim($m['number'] ?? ''), 40, ''),
                'instructions' => Str::limit(trim($m['instructions'] ?? ''), 500, ''),
                'color'        => preg_match('/^#[0-9a-fA-F]{6}$/', $m['color'] ?? '') ? $m['color'] : '#2563eb',
                'enabled'      => (bool) ($m['enabled'] ?? true),
                'logo'         => (string) ($m['logo'] ?? ''),
            ])
            ->filter(fn ($m) => $m['name'] !== '')
            ->values();

        // delete kora method er logo file muche felo
        $keep = $methods->pluck('logo')->filter()->all();
        foreach ($oldMethods as $om) {
            if (! empty($om['logo']) && ! in_array($om['logo'], $keep, true)) {
                $trash[] = $om['logo'];
            }
        }
        $put('payment_methods', $methods->toJson());

        // Custom key/value (removed row hole DB theke o delete hobe)
        $extra = collect(json_decode($data['extra'] ?? '[]', true) ?: [])
            ->filter(fn ($r) => !empty($r['key']) && !in_array($r['key'], self::RESERVED, true))
            ->values();

        foreach ($extra as $r) {
            $put($r['key'], $r['value'] ?? '');
        }

        // shudhu bodlano value gulo, ek query te
        $rows = [];
        foreach ($values as $k => $v) {
            if (! array_key_exists($k, $current) || (string) $current[$k] !== $v) {
                $rows[] = ['tenant_id' => \App\Support\Tenancy::id(), 'key' => (string) $k, 'value' => $v];
            }
        }
        DB::transaction(function () use ($extra, $rows) {
            Setting::whereNotIn('key', array_merge(self::RESERVED, $extra->pluck('key')->all()))->delete();
            if ($rows) {
                Setting::upsert($rows, ['tenant_id', 'key'], ['value']);
            }
        });

        // upsert / query-builder delete() model event fire kore na, tai cache nije clear kori
        Setting::flushCache();

        foreach (array_unique(array_filter($trash)) as $path) {
            ImageStore::delete($path);
        }

        return back()->with('success', 'Settings saved.');
    }

    /**
     * Payment logo save: PNG/JPG/WEBP -> chhoto WebP (transparent thake), SVG -> sanitize kore .svg.
     * Fail hole null (method save hobe, logo shudhu bad jabe).
     */
    private static function storePaymentLogo(\Illuminate\Http\UploadedFile $file): ?string
    {
        $ext = strtolower($file->getClientOriginalExtension());

        if ($ext === 'svg') {
            $clean = self::sanitizeSvg((string) @file_get_contents($file->getRealPath()));
            if ($clean === null) {
                return null;
            }
            $path = \App\Support\Tenancy::dir('payments') . '/' . Str::random(24) . '.svg';
            Storage::disk('public')->put($path, $clean);

            return $path;
        }

        if (! in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true) || ! @getimagesize($file->getRealPath())) {
            return null;
        }

        return ImageStore::store($file, 'payments', 240, 40);
    }

    /** SVG theke script / event handler / external link shob bad dey. Invalid hole null. */
    private static function sanitizeSvg(string $svg): ?string
    {
        if ($svg === '' || strlen($svg) > 1024 * 1024 || preg_match('/<!(DOCTYPE|ENTITY)/i', $svg)) {
            return null;
        }

        $prev = libxml_use_internal_errors(true);
        $doc  = new \DOMDocument();
        $ok   = $doc->loadXML($svg, LIBXML_NONET | LIBXML_NOBLANKS);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        if (! $ok || ! $doc->documentElement || strtolower($doc->documentElement->localName) !== 'svg') {
            return null;
        }

        $badTags = ['script', 'foreignobject', 'iframe', 'object', 'embed', 'style', 'animate', 'set', 'a', 'image', 'audio', 'video', 'link', 'meta'];
        $xp = new \DOMXPath($doc);
        foreach (iterator_to_array($xp->query('//*')) as $el) {
            if (in_array(strtolower($el->localName), $badTags, true) && $el->parentNode) {
                $el->parentNode->removeChild($el);
            }
        }
        foreach (iterator_to_array($xp->query('//*')) as $el) {
            foreach (iterator_to_array($el->attributes) as $attr) {
                $name = strtolower($attr->nodeName);
                $val  = strtolower(trim($attr->nodeValue));
                $isLink = $name === 'href' || str_ends_with($name, ':href');
                if (str_starts_with($name, 'on')
                    || ($isLink && ! str_starts_with($val, '#'))
                    || str_contains($val, 'javascript:')
                    || str_contains($val, 'data:text')
                    || (str_contains($val, 'url(') && ! preg_match('/^url\(\s*[\'"]?#[^)]*\)$/', $val))) {
                    $el->removeAttributeNode($attr);
                }
            }
        }

        return $doc->saveXML($doc->documentElement);
    }
}
