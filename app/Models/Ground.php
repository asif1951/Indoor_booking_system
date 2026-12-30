<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ground extends Model
{
    use \App\Models\Concerns\BelongsToTenant;

    protected $fillable = [
        'name',
        'location',
        'players',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function slots(): HasMany
    {
        return $this->hasMany(RecurringSlot::class, 'ground_id');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }
}