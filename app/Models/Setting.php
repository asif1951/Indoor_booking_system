<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class Setting extends Model
{
    protected $fillable = ['key', 'value'];

    /**
     * Setting save/delete hole footer cache clear hoye jabe.
     */
    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget('footer_settings'));
        static::deleted(fn () => Cache::forget('footer_settings'));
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
        return Cache::remember('footer_settings', 3600, function () {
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
                'site_name'       => $s['site_name'] ?? config('app.name'),
                'logo'            => !empty($s['logo']) ? Storage::url($s['logo']) : null,
                'address'         => $s['address'] ?? null,
                'email'           => $s['contact_email'] ?? null,
                'phones'          => $phones,
                'working_hours'   => $json('working_hours'),
                'hours_mode'      => $s['hours_mode'] ?? 'same',
                'social_links'    => $json('social_links'),
                'payment_methods' => $json('payment_methods'),
                'map_embed'       => $s['map_embed'] ?? null,
            ];
        });
    }
}