<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $fillable = ['name', 'price', 'stock', 'is_active'];

    protected $casts = ['price' => 'float', 'stock' => 'integer', 'is_active' => 'boolean'];
}
