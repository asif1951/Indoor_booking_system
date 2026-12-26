<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Setting;
use Carbon\Carbon;

class VoucherController extends Controller
{
    /** "HH:MM[:SS]" -> minute (0..1439) */
    private function toMin($time): int
    {
        $p = explode(':', substr((string) $time, 0, 5));

        return ((int) ($p[0] ?? 0)) * 60 + (int) ($p[1] ?? 0);
    }

    /** end <= start hole midnight (24:00) dhori */
    private function endMin($start, $end): int
    {
        $s = $this->toMin($start);
        $e = $this->toMin($end);

        return $e <= $s ? 1440 : $e;
    }

    /** minute -> "5:30 PM" */
    private function fmt(int $min): string
    {
        $min = $min % 1440;
        $h   = intdiv($min, 60);
        $m   = $min % 60;

        return (($h % 12) ?: 12) . ':' . str_pad((string) $m, 2, '0', STR_PAD_LEFT) . ' ' . ($h >= 12 ? 'PM' : 'AM');
    }

    /**
     * GET /voucher/{code} — booking confirmation voucher (print / Save as PDF).
     * Ek-i payment e kora shob slot (group) ek voucher e dekhay.
     */
    public function show(string $code)
    {
        $code = strtoupper($code);

        $with = ['slot:id,start_time,end_time,price', 'ground:id,name,location', 'sport:id,name'];

        $booking = Booking::with($with)->where('booking_code', $code)->firstOrFail();

        $group = $booking->transaction_id
            ? Booking::with($with)
                ->where('transaction_id', $booking->transaction_id)
                ->where('customer_phone', $booking->customer_phone)
                ->where('payment_method', $booking->payment_method)
                ->where('booking_date', $booking->booking_date->toDateString())
                ->get()
            : collect([$booking]);

        if ($group->isEmpty()) {
            $group = collect([$booking]);
        }

        $rows = $group
            ->filter(fn ($b) => $b->slot)
            ->sortBy(fn ($b) => $this->toMin($b->slot->start_time))
            ->values();

        $items = $rows->map(fn ($b) => [
            'time'  => $this->fmt($this->toMin($b->slot->start_time)) . ' – ' . $this->fmt($this->endMin($b->slot->start_time, $b->slot->end_time)),
            'price' => (float) $b->price + (float) $b->discount_amount,
        ])->all();

        $startMin = $rows->isNotEmpty() ? $this->toMin($rows->first()->slot->start_time) : 0;
        $endMin   = $rows->isNotEmpty() ? $this->endMin($rows->last()->slot->start_time, $rows->last()->slot->end_time) : 0;
        $minutes  = $rows->sum(fn ($b) => $this->endMin($b->slot->start_time, $b->slot->end_time) - $this->toMin($b->slot->start_time));

        $hours    = intdiv($minutes, 60);
        $mins     = $minutes % 60;
        $duration = trim(($hours ? $hours . ' hr ' : '') . ($mins ? $mins . ' min' : ''));

        // status: sob confirmed hole confirmed, kono pending thakle pending, nahole cancelled
        $statuses = $group->pluck('status')->unique();
        $status   = $statuses->contains('pending') ? 'pending'
            : ($statuses->contains('confirmed') ? 'confirmed' : 'cancelled');

        $site = Setting::footerData();

        return response()
            ->view('voucher', [
                'site'     => $site,
                'b'        => $booking,
                'status'   => $status,
                'codes'    => $group->pluck('booking_code')->sort()->values()->all(),
                'items'    => $items,
                'total'    => (float) $group->sum('price'),
                'discount' => (float) $group->sum('discount_amount'),
                'paid'     => (float) $group->sum('paid_amount'),
                'range'    => $rows->isNotEmpty() ? $this->fmt($startMin) . ' – ' . $this->fmt($endMin) : '—',
                'duration' => $duration ?: '—',
                'date'     => Carbon::parse($booking->booking_date)->format('l, d F Y'),
                'issued'   => Carbon::now('Asia/Dhaka')->format('d M Y, g:i A'),
            ])
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
