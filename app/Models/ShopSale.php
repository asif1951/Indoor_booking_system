<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShopSale extends Model
{
    use \App\Models\Concerns\BelongsToTenant;

    protected $fillable = ['items', 'total', 'discount', 'cost', 'paid', 'customer_name', 'customer_phone', 'payment_method', 'income_id', 'sold_by'];

    protected $casts = ['items' => 'array', 'total' => 'float', 'discount' => 'float', 'cost' => 'float', 'paid' => 'float'];
}
