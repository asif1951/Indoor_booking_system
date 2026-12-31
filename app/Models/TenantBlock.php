<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Client block er history */
class TenantBlock extends Model
{
    public $timestamps = false;

    protected $fillable = ['tenant_id', 'reason', 'message', 'note', 'blocked_by', 'blocked_at', 'unblocked_by', 'unblocked_at'];

    protected function casts(): array
    {
        return ['blocked_at' => 'datetime', 'unblocked_at' => 'datetime'];
    }
}
