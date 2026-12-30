<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GatewayPayment extends Model
{
    use \App\Models\Concerns\BelongsToTenant;

    protected $fillable = ['token', 'gateway', 'order_id', 'gateway_ref', 'amount', 'status', 'trx_id', 'booking_ids', 'voucher_code', 'note'];

    protected function casts(): array
    {
        return ['amount' => 'float', 'booking_ids' => 'array'];
    }
}
