<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShopSale extends Model
{
    protected $fillable = ['items', 'total', 'paid', 'customer_name', 'customer_phone', 'payment_method', 'income_id', 'sold_by'];

    protected $casts = ['items' => 'array', 'total' => 'float', 'paid' => 'float'];
}
