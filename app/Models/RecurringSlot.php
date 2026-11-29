<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RecurringSlot extends Model
{
    protected $fillable = [
        'ground_id',
        'sport_id',
        'start_time',
        'end_time',
        'price',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function ground(): BelongsTo
    {
        return $this->belongsTo(Ground::class);
    }

    public function sport(): BelongsTo
    {
        return $this->belongsTo(ManageSports::class, 'sport_id');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }
}