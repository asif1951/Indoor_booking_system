<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Setting;
use App\Models\SmsSetting;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SmsService
{
    /** Admin booking confirm korle customer ke SMS (group er sob row = ekta SMS) */
    public static function bookingConfirmed(array $bookingIds): void
    {
        try {
            if (! \App\Support\Tenancy::can('sms')) {
                return;
            }
            $cfg = SmsSetting::first();
            if (! $cfg || ! $cfg->enabled || ! $cfg->url) {
                return;
            }

            $bookings = Booking::whereIn('id', $bookingIds)->with('slot:id,start_time,end_time')->get();
            $first = $bookings->first();
            if (! $first || ! $first->customer_phone) {
                return;
            }

            // ekhon porjonto SMS gesilo? tahole abar pathabo na
            if (\App\Support\Tenancy::table('sms_logs')->whereIn('booking_id', $bookingIds)->where('status', 'sent')->exists()) {
                return;
            }

            $starts = $bookings->map(fn ($b) => $b->slot?->start_time)->filter()->sort()->values();
            $ends = $bookings->map(fn ($b) => $b->slot?->end_time)->filter()->sort()->values();

            $dates = $bookings->map(fn ($b) => $b->booking_date->toDateString())->unique()->sort()->values();
            $dateText = $dates->count() > 1
                ? Carbon::parse($dates->first())->format('d M') . ' - ' . Carbon::parse($dates->last())->format('d M Y') . ' (' . $dates->count() . ' days)'
                : Carbon::parse($first->booking_date)->format('d M Y');

            $paid = (float) $bookings->sum('paid_amount');
            $due = max(0, (float) $bookings->sum('price') - $paid);

            $template = $cfg->template ?: SmsSetting::DEFAULT_TEMPLATE;
            if ($first->payment_method === 'free') {
                $template = preg_replace('/Paid:\s*Tk\{paid\},?\s*Due:\s*Tk\{due\}/i', 'Free booking', $template);
            }

            $msg = self::renderOneSms($template, [
                'indoor' => Setting::get('site_name', config('app.name')),
                'date'   => $dateText,
                'start'  => $starts->isNotEmpty() ? self::t($starts->first()) : '',
                'end'    => $ends->isNotEmpty() ? self::t($ends->last()) : '',
                'phone'  => Setting::get('contact_phone', ''),
                'name'   => $first->customer_name,
                'code'   => $first->booking_code,
                'paid'   => self::money($paid),
                'due'    => self::money($due),
            ]);

            self::send($cfg, $first->customer_phone, $msg, $first->id);
        } catch (\Throwable $e) {
            Log::warning('SMS confirm failed: ' . $e->getMessage());
        }
    }

    /** Raw send + log. Returns [bool ok, string response] */
    public static function send(SmsSetting $cfg, string $phone, string $message, ?int $bookingId = null): array
    {
        $number = self::normalize($phone);
        $map = [
            '{api_key}'      => (string) $cfg->api_key,
            '{sender}'       => (string) $cfg->sender_id,
            '{number}'       => $number,
            '{number_local}' => '0' . substr($number, 3),
            '{message}'      => $message,
        ];

        try {
            if (strtoupper($cfg->method) === 'POST') {
                [$base, $query] = array_pad(explode('?', $cfg->url, 2), 2, '');
                parse_str(strtr($query, array_map('rawurlencode', $map)), $form);
                $res = Http::timeout(10)->asForm()->post(strtr($base, array_map('rawurlencode', $map)), $form);
            } else {
                $res = Http::timeout(10)->get(strtr($cfg->url, array_map('rawurlencode', $map)));
            }
            $body = mb_substr(trim((string) $res->body()), 0, 450);
            $json = json_decode($body, true);
            if (is_array($json) && isset($json['response_code'])) {
                // BulkSMSBD: {"response_code":202,"success_message":...,"error_message":""} -> 202 = success
                // (body te "error_message" key thakay keyword check e false "failed" hoto)
                $ok = $res->successful() && (int) $json['response_code'] === 202;
            } else {
                $ok = $res->successful() && ! preg_match('/error|invalid|fail|insufficient|not\s*allowed/i', $body);
            }
        } catch (\Throwable $e) {
            $ok = false;
            $body = mb_substr($e->getMessage(), 0, 450);
        }

        DB::table('sms_logs')->insert([
            'tenant_id' => \App\Support\Tenancy::id(),
            'booking_id' => $bookingId, 'phone' => $number, 'message' => $message,
            'status' => $ok ? 'sent' : 'failed', 'response' => $body,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        SmsStats::record(\App\Support\Tenancy::id(), $ok);

        return [$ok, $body];
    }

    public static function render(string $tpl, array $vars): string
    {
        $pairs = [];
        foreach ($vars as $k => $v) {
            $pairs['{' . $k . '}'] = (string) $v;
        }

        return trim(strtr($tpl, $pairs));
    }

    /**
     * Message ta 1 ta SMS er moddhe rakhe (provider 1 SMS er taka katbe).
     * English (GSM) = 160 character, Bangla / onno unicode = 70.
     * Boro hole age naam, tarpor indoor er naam chhoto hoy; taka / date / time / phone thik thake.
     */
    public static function renderOneSms(string $tpl, array $vars): string
    {
        // Bangla naam thakle puro SMS unicode hoye 70 character e neme jay
        if (! self::isGsm((string) ($vars['name'] ?? ''))) {
            $vars['name'] = 'Customer';
        }

        $msg = self::render($tpl, $vars);
        foreach (['name' => 3, 'indoor' => 8] as $key => $min) {
            $over = self::smsLength($msg) - (self::isGsm($msg) ? 160 : 70);
            if ($over <= 0) {
                break;
            }
            $value = (string) ($vars[$key] ?? '');
            $vars[$key] = rtrim(mb_substr($value, 0, max($min, mb_strlen($value) - $over)));
            $msg = self::render($tpl, $vars);
        }

        return $msg;
    }

    private static function isGsm(string $text): bool
    {
        return preg_match('/^[A-Za-z0-9 \r\n@£$¥èéùìòÇØøÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ!"#¤%&\'()*+,\-.\/:;<=>?¡ÄÖÑÜ§¿äöñüà^{}\\\\\[\]~|€]*$/u', $text) === 1;
    }

    /** GSM er kichu chinho 2 character dhore */
    private static function smsLength(string $text): int
    {
        return mb_strlen($text) + (self::isGsm($text) ? preg_match_all('/[\^{}\\\\\[\]~|€]/u', $text) : 0);
    }

    public static function money(float $amount): string
    {
        return rtrim(rtrim(number_format($amount, 2, '.', ''), '0'), '.');
    }

    /** 01XXXXXXXXX -> 8801XXXXXXXXX */
    public static function normalize(string $phone): string
    {
        $d = preg_replace('/\D+/', '', $phone);
        if (str_starts_with($d, '880')) {
            return $d;
        }
        if (str_starts_with($d, '0')) {
            return '88' . $d;
        }

        return '880' . $d;
    }

    private static function t($time): string
    {
        return Carbon::parse($time)->format('g:i A');
    }
}
