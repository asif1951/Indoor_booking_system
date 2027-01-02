<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class Setting extends Model
{
    use \App\Models\Concerns\BelongsToTenant;

    protected $fillable = ['key', 'value'];

    /**
     * Setting save/delete hole footer cache clear hoye jabe.
     */
    protected static function booted(): void
    {
        static::saved(fn () => self::flushCache());
        static::deleted(fn () => self::flushCache());
    }

    /**
     * Setting cache (footer + all settings) clear kore.
     */
    public static function flushCache(): void
    {
        Cache::forget(\App\Support\Tenancy::key('footer_settings'));
        Cache::forget(\App\Support\Tenancy::key('all_settings'));
    }

    /**
     * ⚡ Sob setting key => value (proti request e DB hit na kore 1 ghonta cache).
     */
    public static function allCached(): array
    {
        return self::withHero(self::withName(Cache::remember(\App\Support\Tenancy::key('all_settings'), 3600, fn () => static::pluck('value', 'key')->toArray())));
    }

    /** Home page er hero er shuru r lekha; client Settings theke bodlay. Ek line = ek bare type hoy, {name} = site er nam */
    public const HERO = [
        'hero_badge' => 'Indoor Football Facility',
        'hero_lines' => "মাঠ বুকিং হোক সহজে\nবন্ধুরা রেডি, মাঠও রেডি!\nখেলা জমবে {name}-এ",
        'hero_text'  => "Play with your friends, family or team.\nBook indoor football fields easily and enjoy the game, rain or shine!",
    ];

    /** Client je lekha khali rekheche shudhu segulo te shuru r lekha boshe */
    private static function withHero(array $s): array
    {
        // ager 2 line er title
        if (empty($s['hero_lines']) && (! empty($s['hero_title']) || ! empty($s['hero_highlight']))) {
            $s['hero_lines'] = (($s['hero_title'] ?? '') ?: 'Book Your') . ' ' . (($s['hero_highlight'] ?? '') ?: 'Game Time');
        }
        foreach (self::HERO as $key => $text) {
            $s[$key] = trim((string) ($s[$key] ?? '')) ?: $text;
        }

        return $s;
    }

    /** Site er nam (SMS, title, voucher). Purono khali nam hole client er business name. */
    public static function siteName(): string
    {
        return self::allCached()['site_name'];
    }

    /** Je je jaygay logo r pashe nam lukano jay */
    public const NAME_PLACES = ['navbar', 'footer', 'reports'];

    /**
     * logo_only: kon jaygay nam chara shudhu logo dekhabe (hide_name = "navbar,footer"). Logo na thakle nam shob jaygay.
     * site_name kokhono khali thake na: title, Google, SMS e lage.
     */
    private static function withName(array $s): array
    {
        // hide_name age chhilo na: tokhon nam khali rakhle shob jaygay shudhu logo dekhato
        $hide = isset($s['hide_name'])
            ? explode(',', (string) $s['hide_name'])
            : (isset($s['site_name']) && trim((string) $s['site_name']) === '' ? self::NAME_PLACES : []);
        $s['logo_only'] = [];
        foreach (self::NAME_PLACES as $place) {
            $s['logo_only'][$place] = ! empty($s['logo']) && in_array($place, $hide, true);
        }
        $s['site_name'] = trim((string) ($s['site_name'] ?? '')) ?: self::fallbackName();

        return $s;
    }

    public static function fallbackName(): string
    {
        return \App\Support\Tenancy::current()?->name ?: (string) config('app.name');
    }

    /**
     * Convenience: get a setting value by key with optional default.
     */
    public static function get(string $key, $default = null)
    {
        return static::where('key', $key)->value('value') ?? $default;
    }

    /**
     * Convenience: set a setting value by key.
     */
    public static function set(string $key, $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    /**
     * Footer er sob data (PublicFooter.vue te use hoy).
     */
    public static function footerData(): array
    {
        return self::withName(Cache::remember(\App\Support\Tenancy::key('footer_settings'), 3600, function () {
            $s = static::query()->pluck('value', 'key');

            $json = function (string $key) use ($s): array {
                $decoded = json_decode($s[$key] ?? '[]', true);
                return is_array($decoded) ? $decoded : [];
            };

            // contact_phones na thakle purono contact_phone use hobe
            $phones = $json('contact_phones');
            if (empty($phones) && !empty($s['contact_phone'])) {
                $phones = [['label' => 'Primary', 'number' => $s['contact_phone']]];
            }

            return [
                'site_name'       => $s['site_name'] ?? null,
                'hide_name'       => $s['hide_name'] ?? null,
                'logo'            => !empty($s['logo']) ? Storage::url($s['logo']) : null,
                'address'         => $s['address'] ?? null,
                'email'           => $s['contact_email'] ?? null,
                'phones'          => $phones,
                'working_hours'   => $json('working_hours'),
                'hours_mode'      => $s['hours_mode'] ?? 'same',
                'social_links'    => $json('social_links'),
                'payment_methods' => array_map(function ($m) {
                    $m['logo_url'] = ! empty($m['logo']) ? Storage::url($m['logo']) : null;
                    unset($m['logo']);
                    return $m;
                }, $json('payment_methods')),
                // map set na thakle address theke map
                'map_embed'       => ($s['map_embed'] ?? '') ?: (! empty($s['address'])
                    ? 'https://maps.google.com/maps?q=' . rawurlencode($s['address']) . '&z=15&output=embed'
                    : null),
            ];
        }));
    }
}