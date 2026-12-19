<?php

namespace App\Http\Controllers\Admin;

use App\Services\ImageStore;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;

class SettingController extends Controller
{
    private const RESERVED = [
        'site_name', 'contact_phone', 'contact_phones', 'contact_email', 'address', 'map_embed',
        'working_hours', 'hours_mode', 'payment_methods', 'social_links', 'logo', 'hero_image',
        'mission', 'vision', 'about_image', 'featured_venue_image', 'default_players',
        'advance_mode', 'advance_value',
    ];

    private const PLATFORMS = [
        'facebook', 'instagram', 'youtube', 'tiktok', 'whatsapp', 'x', 'linkedin', 'custom',
    ];

    public function index()
    {
        return Inertia::render('Admin/Settings/Index', [
            'settings' => Setting::select('key', 'value')->get(),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'site_name'                   => ['required', 'string', 'max:120'],
            'default_players'             => ['nullable', 'string', 'max:30'],
            'contact_email'               => ['nullable', 'email', 'max:120'],
            'contact_phones'              => ['nullable', 'json'],
            'social_links'                => ['nullable', 'json'],
            'address'                     => ['nullable', 'string', 'max:500'],
            'mission'                     => ['nullable', 'string', 'max:2000'],
            'vision'                      => ['nullable', 'string', 'max:2000'],
            'map_embed'                   => ['nullable', 'string', 'max:1500'],
            'logo'                        => ['nullable', 'image', 'max:10240'],
            'hero_image'                  => ['nullable', 'image', 'max:10240'],
            'about_image'                 => ['nullable', 'image', 'max:10240'],
            'featured_venue_image'        => ['nullable', 'image', 'max:10240'],
            'remove_logo'                 => ['nullable', 'boolean'],
            'remove_hero_image'           => ['nullable', 'boolean'],
            'remove_about_image'          => ['nullable', 'boolean'],
            'remove_featured_venue_image' => ['nullable', 'boolean'],
            'hours_mode'                  => ['nullable', 'in:same,custom'],
            'advance_mode'                => ['required', 'in:percent,fixed'],
            'advance_value'               => ['required', 'numeric', 'min:0', 'max:1000000'],
            'working_hours'               => ['nullable', 'json'],
            'payment_methods'             => ['nullable', 'json'],
            'extra'                       => ['nullable', 'json'],
        ]);

        $put = fn (string $k, $v) => Setting::updateOrCreate(['key' => $k], ['value' => $v]);

        // Basic
        foreach (['site_name', 'contact_email', 'address', 'mission', 'vision'] as $k) {
            $put($k, $data[$k] ?? '');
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
            'hero_image'           => 'remove_hero_image',
            'about_image'          => 'remove_about_image',
            'featured_venue_image' => 'remove_featured_venue_image',
        ] as $key => $flag) {
            $old = Setting::where('key', $key)->value('value');

            if ($request->hasFile($key)) {
                // notun chobi compress kore save, tarpor purono file muche felo
                [$w, $kb] = match ($key) {
                    'logo'       => [600, 80],
                    'hero_image' => [1920, 400],
                    default      => [1400, 300],
                };
                $upload = $request->file($key);
                if ($key === 'logo') {
                    // solid kalo background thakle transparent kore dey (light + dark navbar e clean dekhabe)
                    $upload = \App\Services\LogoCleaner::clean($upload);
                }
                $put($key, ImageStore::store($upload, 'settings', $w, $kb));
                ImageStore::delete($old);
            } elseif ($request->boolean($flag) && $old) {
                ImageStore::delete($old);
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

        // Payment methods
        $methods = collect(json_decode($data['payment_methods'] ?? '[]', true) ?: [])
            ->map(fn ($m) => [
                'id'           => (string) ($m['id'] ?? Str::random(7)),
                'provider'     => (string) ($m['provider'] ?? 'custom'),
                'name'         => Str::limit(trim($m['name'] ?? ''), 50, ''),
                'type'         => in_array($m['type'] ?? '', ['Personal', 'Agent', 'Merchant']) ? $m['type'] : 'Personal',
                'number'       => Str::limit(trim($m['number'] ?? ''), 40, ''),
                'instructions' => Str::limit(trim($m['instructions'] ?? ''), 500, ''),
                'color'        => preg_match('/^#[0-9a-fA-F]{6}$/', $m['color'] ?? '') ? $m['color'] : '#2563eb',
                'enabled'      => (bool) ($m['enabled'] ?? true),
            ])
            ->filter(fn ($m) => $m['name'] !== '')
            ->values();
        $put('payment_methods', $methods->toJson());

        // Custom key/value (removed row hole DB theke o delete hobe)
        $extra = collect(json_decode($data['extra'] ?? '[]', true) ?: [])
            ->filter(fn ($r) => !empty($r['key']) && !in_array($r['key'], self::RESERVED, true))
            ->values();

        Setting::whereNotIn('key', array_merge(self::RESERVED, $extra->pluck('key')->all()))->delete();
        foreach ($extra as $r) {
            $put($r['key'], $r['value'] ?? '');
        }

        // query-builder delete() model event fire kore na, tai cache nije clear kori
        Setting::flushCache();

        return back()->with('success', 'Settings saved.');
    }
}