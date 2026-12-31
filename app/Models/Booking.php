<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

class Booking extends Model
{
    use \App\Models\Concerns\BelongsToTenant;

    /** Ek booking (multi-hour holeo) = phone + date + payment method + transaction; transaction na thakle nijei */
    public const GROUP_SQL = "CONCAT_WS('|', customer_phone, booking_date, IFNULL(payment_method, ''),
        CASE WHEN transaction_id IS NULL OR transaction_id IN ('', '0') THEN CONCAT('#', id) ELSE transaction_id END)";

    protected $fillable = [
        'ground_id',
        'customer_name',
        'customer_phone',
        'recurring_slot_id',
        'sport_id',
        'booking_date',
        'price',
        'paid_amount',
        'discount_amount',
        'booking_code',
        'status',
        'payment_method',
        'free_reason',
        'free_by',
        'transaction_id',
        'screenshot_path',
    ];

    protected static function booted(): void
    {
        $forget = function (Booking $b) {
            $date = $b->booking_date?->toDateString();
            if ($date) {
                Cache::forget(\App\Support\Tenancy::key('home.bookings.v1:' . $date));
            }
        };
        static::saved($forget);
        // confirm howa customer list e joma (ek number ek bar)
        static::saved(function (Booking $b) {
            if ($b->status === 'confirmed' && ($b->wasRecentlyCreated || $b->wasChanged(['status', 'customer_name', 'customer_phone']))) {
                Customer::remember([$b]);
            }
        });
        static::deleted($forget);
    }

    protected function casts(): array
    {
        return [
            'booking_date' => 'date',
            'price'        => 'decimal:2',
            'paid_amount'  => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'due_amount'   => 'decimal:2',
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