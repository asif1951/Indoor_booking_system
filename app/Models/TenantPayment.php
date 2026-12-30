<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Client er subscription payment */
class TenantPayment extends Model
{
    protected $fillable = ['tenant_id', 'plan_id', 'amount', 'months', 'method', 'note', 'expires_at'];

    protected function casts(): array
    {
        return ['amount' => 'float', 'expires_at' => 'date'];
    }
}
