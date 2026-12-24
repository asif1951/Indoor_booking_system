<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShopSale extends Model
{
    protected $fillable = ['items', 'total', 'payment_method', 'income_id', 'sold_by'];

    protected $casts = ['items' => 'array', 'total' => 'float'];
}
