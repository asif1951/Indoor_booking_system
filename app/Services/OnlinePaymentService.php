<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\GatewayPayment;
use App\Models\PaymentGateway;
use App\Models\RecurringSlot;
use App\Services\Gateways\Bkash;
use App\Services\Gateways\Driver;
use App\Services\Gateways\Nagad;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Online payment: age slot "pending" booking diye dhore rakha hoy, gateway theke taka
 * verify hole confirmed + paid; na hole cancelled (slot abar khali).
 */
class OnlinePaymentService
{
    public const WAIT_MINUTES = 15;

    public function driver(string $gateway): Driver
    {
        $config = PaymentGateway::where('gateway', $gateway)->firstOrFail();

        return $gateway === 'bkash' ? new Bkash($config) : new Nagad($config);
    }

    /**
     * @param bool $returned customer success niye fire eseche
     * @param bool $giveUp    somoy shesh / customer fire eseche taka na diye
     * @param bool $cancelled customer cancel / failure niye fire eseche
     */
    public function settle(GatewayPayment $payment, bool $returned, bool $giveUp = false, bool $cancelled = false): GatewayPayment
    {
        return Cache::lock(\App\Support\Tenancy::key('gateway_payment:' . $payment->id), 90)->block(45, function () use ($payment, $returned, $giveUp, $cancelled) {
            $payment->refresh();
            if (in_array($payment->status, ['booked', 'paid_unbooked'], true)) {
                return $payment;
            }

            // slot already onno keu niye nile bKash e taka katai bondho
            $execute = $returned && ($payment->gateway !== 'bkash' || $this->canTake($payment));

            try {
                $result = $this->driver($payment->gateway)->confirm($payment, $execute);
            } catch (\Throwable $e) {
                Log::warning('Gateway confirm failed', ['order' => $payment->order_id, 'error' => $e->getMessage()]);
                $result = ['state' => 'unknown'];
            }

            if ($result['state'] === 'paid') {
                $this->finish($payment, $result['trx']);
            } elseif ($result['state'] === 'unpaid' || ($giveUp && ($cancelled || $payment->created_at->lt(now()->subHour())))) {
                // expiry te uttor na pele 1 ghonta porjonto abar check kori
                $this->release($payment, 'Not paid');
            }

            return $payment;
        });
    }

    public function release(GatewayPayment $payment, string $note): void
    {
        Booking::whereIn('id', $payment->booking_ids)->where('status', 'pending')->where('paid_amount', 0)->update(['status' => 'cancelled']);
        $payment->update(['status' => 'failed', 'note' => mb_substr($note, 0, 255)]);
    }

    /** Ei payment er slot gulo ekhono nijer kora jay? */
    private function canTake(GatewayPayment $payment): bool
    {
        $mine = Booking::with('slot:id,ground_id,start_time,end_time')->whereIn('id', $payment->booking_ids)->get();
        if ($mine->isEmpty()) {
            return false;
        }
        // payment cholar somoy admin cancel korle abar chalu kora hobe na
        if ($payment->status === 'initiated' && $mine->contains(fn ($b) => $b->status === 'cancelled')) {
            return false;
        }
        $lost = $mine->where('status', 'cancelled');
        if ($lost->isEmpty()) {
            return true;
        }

        $others = Booking::with('slot:id,ground_id,start_time,end_time')
            ->whereDate('booking_date', $mine->first()->booking_date)
            ->whereIn('status', ['pending', 'confirmed'])
            ->whereNotIn('id', $payment->booking_ids)
            ->get()->filter->slot;

        return $lost->every(function ($b) use ($others) {
            [$s, $e] = \App\Models\ClosedDate::range($b->slot->start_time, $b->slot->end_time);

            return ! $others->contains(function ($o) use ($b, $s, $e) {
                [$os, $oe] = \App\Models\ClosedDate::range($o->slot->start_time, $o->slot->end_time);

                return (int) $o->slot->ground_id === (int) $b->slot->ground_id && $os < $e && $oe > $s;
            });
        });
    }

    private function finish(GatewayPayment $payment, string $trx): void
    {
        $booked = false;
        if ($this->canTake($payment)) {
            try {
                DB::transaction(function () use ($payment, $trx) {
                    $rows = Booking::whereIn('id', $payment->booking_ids)->orderBy('id')->lockForUpdate()->get();
                    $paid = AdvancePayment::split($payment->amount, $rows->map(fn ($b) => (float) $b->price)->all());
                    foreach ($rows->values() as $i => $b) {
                        $b->update(['status' => 'confirmed', 'paid_amount' => $paid[$i], 'transaction_id' => $trx]);
                    }
                    $payment->update(['status' => 'booked', 'trx_id' => $trx, 'note' => null]);
                });
                $booked = true;
            } catch (QueryException $e) {
                $payment->refresh();
                Log::warning('Paid booking could not be saved', ['order' => $payment->order_id, 'error' => $e->getMessage()]);
            }
        }

        if (! $booked) {
            $payment->update(['status' => 'paid_unbooked', 'trx_id' => $trx, 'note' => 'Money received but the slot was no longer free. Refund or rebook.']);
            Log::error('Online payment needs refund or rebooking', ['order' => $payment->order_id, 'trx' => $trx]);

            return;
        }

        $ids = $payment->booking_ids;
        $first = Booking::with('slot')->whereIn('id', $ids)->orderBy('id')->get();
        $info = [
            'ground_id' => $first->first()->ground_id,
            'date'      => $first->first()->booking_date->toDateString(),
            'start'     => (string) $first->first()->slot?->start_time,
            'end'       => (string) $first->last()->slot?->end_time,
            'count'     => $first->count(),
            'code'      => $payment->voucher_code,
        ];
        dispatch(function () use ($ids, $info) {
            SmsService::bookingConfirmed($ids);
            app(BookingPushService::class)->newBooking($info);
        })->afterResponse();
    }

    /** Payment shesh na kora booking gulor slot chhere dei (taka gele confirm kore) */
    public function expireOld(): void
    {
        GatewayPayment::where('status', 'initiated')
            ->where('created_at', '<', now()->subMinutes(self::WAIT_MINUTES))
            ->orderBy('id')->limit(3)->get()
            ->each(function (GatewayPayment $p) {
                try {
                    $this->settle($p, false, true);
                } catch (\Throwable $e) {
                    Log::warning('Gateway expiry failed', ['order' => $p->order_id, 'error' => $e->getMessage()]);
                }
            });
    }
}
