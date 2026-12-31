<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Client er pathano subscription payment (super admin approve kore, ba gateway nije confirm kore) */
class SubscriptionPayment extends Model
{
    protected $fillable = ['tenant_id', 'plan_id', 'months', 'amount', 'method', 'gateway', 'status', 'trx_id', 'trx_key', 'sender', 'note',
        'token', 'order_id', 'gateway_ref', 'tenant_payment_id', 'decided_by', 'decided_at'];

    protected function casts(): array
    {
        return ['amount' => 'float', 'months' => 'integer', 'decided_at' => 'datetime'];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public static function trxKey(string $trx): string
    {
        return strtoupper(preg_replace('/\s+/', '', $trx));
    }
}
