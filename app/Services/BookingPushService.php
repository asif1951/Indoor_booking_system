<?php

namespace App\Services;

use App\Models\Ground;
use App\Models\PushSubscription;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

/**
 * Admin der phone / laptop e Web Push notification pathay (free — kono charge nai).
 * Lock screen e customer er naam/phone dekhano hoy na, shudhu slot er somoy.
 */
class BookingPushService
{
    private function configured(): bool
    {
        return (bool) config('webpush.public_key') && (bool) config('webpush.private_key');
    }

    /** Pending booking count — sidebar badge er moto (multi-hour booking = 1). */
    public static function pendingCount(): int
    {
        // Ekta SQL query — row gulo PHP te anar dorkar nai (5s por por call hoy)
        $r = \Illuminate\Support\Facades\DB::selectOne(
            "SELECT
                SUM(CASE WHEN transaction_id IS NULL OR transaction_id IN ('', '0') THEN 1 ELSE 0 END) AS single,
                COUNT(DISTINCT CASE WHEN transaction_id IS NOT NULL AND transaction_id NOT IN ('', '0')
                    THEN CONCAT_WS('|', customer_phone, DATE(booking_date), payment_method, transaction_id) END) AS grouped
             FROM bookings WHERE tenant_id = ? AND status = 'pending'",
            [\App\Support\Tenancy::id()]
        );

        return (int) ($r->single ?? 0) + (int) ($r->grouped ?? 0);
    }

    private function fmt(string $time): string
    {
        $p = explode(':', substr($time, 0, 5));
        $h = (int) ($p[0] ?? 0);
        $m = (int) ($p[1] ?? 0);

        return (($h % 12) ?: 12) . ($m ? ':' . str_pad((string) $m, 2, '0', STR_PAD_LEFT) : '') . ' ' . ($h >= 12 && $h < 24 ? 'PM' : 'AM');
    }

    /**
     * Notun booking hole sob admin device e pathay.
     *
     * @param  array{ground_id:?int,date:string,start:string,end:string,count:int,code:string}  $info
     */
    public function newBooking(array $info): void
    {
        if (! $this->configured() || ! \App\Support\Tenancy::can('push')) {
            return;
        }

        try {
            $ground = ! empty($info['ground_id']) ? Ground::whereKey($info['ground_id'])->value('name') : null;

            $when = Carbon::parse($info['date'])->format('D, d M');
            $time = $this->fmt($info['start']) . ' – ' . $this->fmt($info['end']);

            $this->send(PushSubscription::query()->get(), [
                'title' => 'New booking request',
                'body'  => trim(($ground ? $ground . ' · ' : '') . $time . ' · ' . $when),
                'url'   => '/admin/bookings',
                'tag'   => 'booking-' . $info['code'],
                'badge' => self::pendingCount(), // app icon er upor count
            ]);
        } catch (\Throwable $e) {
            Log::warning('Booking push failed: ' . $e->getMessage());
        }
    }

    /**
     * @param  \Illuminate\Support\Collection<int, PushSubscription>  $subs
     * @return int  koyta device e gelo
     */
    public function send($subs, array $payload): int
    {
        if (! $this->configured() || $subs->isEmpty()) {
            return 0;
        }

        $webPush = new WebPush([
            'VAPID' => [
                'subject'    => config('webpush.subject'),
                'publicKey'  => config('webpush.public_key'),
                'privateKey' => config('webpush.private_key'),
            ],
        ], ['TTL' => 3600, 'urgency' => 'high'], new \GuzzleHttp\Client([
            'timeout'         => 6,   // booking/server dhimi hobe na — beshi hole chere dibe
            'connect_timeout' => 3,
            'http_errors'     => false,
        ]));

        $json   = json_encode($payload + ['icon' => '/icons/icon-192.png'], JSON_UNESCAPED_UNICODE);
        $byHash = [];

        foreach ($subs as $s) {
            $byHash[$s->endpoint_hash] = $s;
            $webPush->queueNotification(
                Subscription::create([
                    'endpoint'        => $s->endpoint,
                    'publicKey'       => $s->p256dh,
                    'authToken'       => $s->auth,
                    'contentEncoding' => 'aes128gcm',
                ]),
                $json
            );
        }

        $ok = 0;
        foreach ($webPush->flush() as $report) {
            if ($report->isSuccess()) {
                $ok++;
                continue;
            }
            // 404 / 410 = subscription mora (app uninstall / permission off) — muche felo
            if ($report->isSubscriptionExpired()) {
                PushSubscription::where('endpoint_hash', PushSubscription::hashFor($report->getEndpoint()))->delete();
            }
        }

        return $ok;
    }
}
