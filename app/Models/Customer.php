<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    use \App\Models\Concerns\BelongsToTenant;

    protected $fillable = ['phone', 'name'];

    /** +8801..., 8801..., 01... shob ek e format; bhul number hole null */
    public static function normalizePhone(?string $phone): ?string
    {
        $d = preg_replace('/\D+/', '', (string) $phone);
        if (str_starts_with($d, '880')) {
            $d = substr($d, 2);
        }

        return preg_match('/^01\d{9}$/', $d) ? $d : null;
    }

    /**
     * Booking row gulo theke customer save. Ek number ek bar-i; naam alada hole shesh ta boshe.
     *
     * @param  iterable<object>  $bookings  customer_name, customer_phone
     */
    public static function remember(iterable $bookings): void
    {
        $rows = [];
        foreach ($bookings as $b) {
            if ($phone = self::normalizePhone($b->customer_phone)) {
                $rows[$phone] = ['tenant_id' => \App\Support\Tenancy::id(), 'phone' => $phone, 'name' => (string) $b->customer_name, 'created_at' => now(), 'updated_at' => now()];
            }
        }

        if ($rows) {
            static::upsert(array_values($rows), ['tenant_id', 'phone'], ['name', 'updated_at']);
        }
    }
}
