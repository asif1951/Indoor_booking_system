<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Income extends Model
{
    protected $fillable = [
        'source',
        'title',
        'amount',
        'income_date',
        'note',
    ];

    protected $casts = [
        'amount'      => 'float',
        'income_date' => 'date:Y-m-d',
    ];
}