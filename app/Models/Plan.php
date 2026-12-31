<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Plan extends Model
{
    protected $fillable = ['name', 'description', 'price_monthly', 'price_yearly', 'features', 'max_grounds', 'max_users', 'is_active'];

    protected function casts(): array
    {
        return ['features' => 'array', 'price_monthly' => 'float', 'price_yearly' => 'float', 'max_grounds' => 'integer', 'max_users' => 'integer', 'is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget('saas.plans'));
        static::deleted(fn () => Cache::forget('saas.plans'));
    }

    /** id => [name, features, max_grounds, max_users]; plan bodlale sathe sathe shob client e lage */
    public static function cached(): array
    {
        return Cache::remember('saas.plans', 3600, fn () => static::all()->mapWithKeys(fn ($p) => [$p->id => [
            'name' => $p->name, 'features' => $p->features ?? [], 'max_grounds' => $p->max_grounds, 'max_users' => $p->max_users,
        ]])->all());
    }
}
