<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Staff extends Model
{
    use \App\Models\Concerns\BelongsToTenant;

    protected $table = 'staff';

    protected $fillable = [
        'name',
        'designation',
        'phone',
        'salary',
        'joining_date',
        'is_active',
    ];

    protected $casts = [
        'salary'       => 'decimal:2',
        'joining_date' => 'date:Y-m-d',
        'is_active'    => 'boolean',
    ];
}