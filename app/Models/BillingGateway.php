<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Super admin er merchant API key (client der PaymentGateway theke alada) */
class BillingGateway extends Model
{
    protected $fillable = ['gateway', 'enabled', 'sandbox', 'credentials'];

    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'sandbox' => 'boolean', 'credentials' => 'encrypted:array'];
    }
}
