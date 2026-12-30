<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentGateway extends Model
{
    use \App\Models\Concerns\BelongsToTenant;

    /** Prottek gateway er ki ki tothyo lage */
    public const FIELDS = [
        'bkash' => ['app_key', 'app_secret', 'username', 'password', 'base_url'],
        'nagad' => ['merchant_id', 'merchant_number', 'private_key', 'public_key'],
    ];

    protected $fillable = ['gateway', 'enabled', 'sandbox', 'credentials'];

    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'sandbox' => 'boolean', 'credentials' => 'encrypted:array'];
    }

    /** @return string[] chalu gateway gulo */
    public static function active(): array
    {
        if (! \App\Support\Tenancy::can('gateway')) {
            return [];
        }

        return static::where('enabled', true)->pluck('gateway')->all();
    }
}
