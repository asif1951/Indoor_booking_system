<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Booking extends Model
{
    protected $fillable = [
        'ground_id',
        'customer_name',
        'customer_phone',
        'recurring_slot_id',
        'sport_id',
        'booking_date',
        'price',
        'booking_code',
        'status',
        'payment_method',
        'transaction_id',
        'screenshot_path',
    ];

    protected function casts(): array
    {
        return [
            'booking_date' => 'date',
            'price'        => 'decimal:2',
        ];
    }

    public function slot(): BelongsTo
    {
        return $this->belongsTo(RecurringSlot::class, 'recurring_slot_id');
    }

    /**
     * ✅ Sport relationship — NEW
     */
    public function sport(): BelongsTo
    {
        return $this->belongsTo(ManageSports::class, 'sport_id');
    }

    /**
     * ✅ Ground relationship — NEW
     */
    public function ground(): BelongsTo
    {
        return $this->belongsTo(Ground::class, 'ground_id');
    }
}