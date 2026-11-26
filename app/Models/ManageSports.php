<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ManageSports extends Model
{
    protected $table = 'manage_sports';

    protected $fillable = [
        'name',
        'description',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function slots(): HasMany
    {
        return $this->hasMany(RecurringSlot::class, 'sport_id');
    }
}