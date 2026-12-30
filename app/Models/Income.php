<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Income extends Model
{
    use \App\Models\Concerns\BelongsToTenant;

    protected $fillable = [
        'income_category_id',
        'source',
        'title',
        'amount',
        'income_date',
        'note',
        'shop_sale_id',
    ];

    protected $casts = [
        'amount'      => 'float',
        'income_date' => 'date:Y-m-d',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(IncomeCategory::class, 'income_category_id');
    }
}