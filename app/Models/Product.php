<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use \App\Models\Concerns\BelongsToTenant;

    protected $fillable = ['name', 'cost_price', 'price', 'stock', 'is_active'];

    protected $casts = ['cost_price' => 'float', 'price' => 'float', 'stock' => 'integer', 'is_active' => 'boolean'];
}
