<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RecurringSlot extends Model
{
    use \App\Models\Concerns\BelongsToTenant;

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

    /** Inactive ground er slot bad (ground chhara purono slot thakbe) */
    public function scopeOnActiveGround($query)
    {
        return $query->where(fn ($w) => $w->whereNull('ground_id')
            ->orWhereHas('ground', fn ($g) => $g->where('is_active', true)));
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