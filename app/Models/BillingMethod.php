<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Super admin er payment number: client ekhane subscription er taka pathay */
class BillingMethod extends Model
{
    protected $fillable = ['name', 'number', 'type', 'instructions', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
