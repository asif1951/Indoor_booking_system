<?php

namespace App\Services;

use App\Models\BillingGateway;
use App\Models\Plan;
use App\Models\SubscriptionPayment;
use App\Models\Tenant;
use App\Models\TenantPayment;
use App\Services\Gateways\Bkash;
use App\Services\Gateways\Driver;
use App\Services\Gateways\Nagad;
use App\Support\Tenancy;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** Client er subscription: dam, meyad barano, gateway payment confirm */
class SubscriptionService
{
    /** Client 1 theke eto mash porjonto joto khushi nite pare */
    public const MAX_MONTHS = 60;
    public const REMIND_DAYS = 7;

    /** @return array{list:float,amount:float} plan er dam, ar client er discount bad diye dam */
    public static function price(Tenant $tenant, Plan $plan, int $months): array
    {
        $monthly = (float) $plan->price_monthly;
        $yearly = (float) $plan->price_yearly ?: $monthly * 12;
        $list = intdiv($months, 12) * $yearly + ($months % 12) * $monthly;
        $off = match ($tenant->discount_type) {
            'percent' => $list * (float) $tenant->discount_value / 100,
            'fixed' => (float) $tenant->discount_value * $months,
            default => 0,
        };

        return ['list' => round($list, 2), 'amount' => max(0, round($list - $off, 2))];
    }

    /**
     * Meyad baray + ayer hishab e likhe. Meyad baki thakle tar por theke, na hole aj theke.
     * $keepOpen: client er kono meyad na thakle (no expiry) notun kore meyad boshabe na.
     *
     * @return array{0: TenantPayment, 1: Tenant}
     */
    public static function extend(int $tenantId, ?int $planId, int $months, float $amount, ?string $method, ?string $note, ?string $by, bool $keepOpen = false): array
    {
        return DB::transaction(function () use ($tenantId, $planId, $months, $amount, $method, $note, $by, $keepOpen) {
            $t = Tenant::whereKey($tenantId)->lockForUpdate()->firstOrFail();
            $from = $t->expires_at && $t->expires_at->isFuture() ? $t->expires_at : Carbon::today();
            $until = $keepOpen && ! $t->expires_at ? null : $from->copy()->addMonthsNoOverflow($months);
            $t->update(['plan_id' => $planId ?? $t->plan_id, 'expires_at' => $until]);
            $paid = TenantPayment::create(['tenant_id' => $t->id, 'plan_id' => $t->plan_id, 'amount' => $amount, 'months' => $months,
                'method' => $method, 'note' => $note, 'expires_at' => $until]);
            // taka baki chhilo bole block: taka pele nijei khule. Onno karon e block hole super admin nije khulbe.
            if ($t->isBlocked() && in_array($t->block_reason, [null, 'payment'], true)) {
                $t->unblock($by);
            }

            return [$paid, $t];
        });
    }

    /** Hate pathano ba gateway payment -> approved + meyad barano. Duibar dakleo ekbar-i kaj kore. */
    public static function approve(SubscriptionPayment $payment, ?string $by, ?string $trx = null, ?int $months = null, ?float $amount = null): bool
    {
        return DB::transaction(function () use ($payment, $by, $trx, $months, $amount) {
            // shob payment ek line e: ek-i transaction ID duidik theke eksathe asleo ekbar gonbe
            Tenant::whereKey($payment->tenant_id)->lockForUpdate()->firstOrFail();
            $p = SubscriptionPayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $open = $p->gateway ? ['initiated', 'failed'] : ['pending'];
            if (! in_array($p->status, $open, true)) {
                return false;
            }
            $done = ['status' => 'approved', 'decided_by' => $by, 'decided_at' => now(), 'note' => null];

            if ($p->gateway) {
                $key = SubscriptionPayment::trxKey((string) $trx);
                $same = SubscriptionPayment::where('trx_key', $key)->lockForUpdate()->first();
                if ($same?->status === 'approved') {
                    // ei taka age hate approve kora hoyeche
                    $p->update(['trx_id' => $trx, 'note' => 'Already counted from the Transaction ID.'] + $done);

                    return false;
                }
                $same?->update(['status' => 'rejected', 'trx_key' => null, 'note' => 'Confirmed automatically by the payment gateway.', 'decided_at' => now()]);
                $done += ['trx_id' => $trx, 'trx_key' => $key];
            }

            $months ??= $p->months;
            $amount ??= $p->amount;
            [$paid] = self::extend($p->tenant_id, null, $months, $amount, mb_substr($p->method, 0, 30), 'TrxID ' . ($trx ?? $p->trx_id), $by, true);
            $p->update($done + ['months' => $months, 'amount' => $amount, 'tenant_payment_id' => $paid->id]);

            return true;
        });
    }

    // ---------- gateway ----------

    /** Client der jonno chalu gateway. Test (sandbox) mode e shudhu super admin dekhe, na hole nokol takay meyad barto. */
    public static function gateways(bool $testToo = false): array
    {
        return BillingGateway::where('enabled', true)->when(! $testToo, fn ($q) => $q->where('sandbox', false))->pluck('gateway')->all();
    }

    private static function driver(string $gateway): Driver
    {
        $config = BillingGateway::where('gateway', $gateway)->firstOrFail();

        return $gateway === 'bkash' ? new Bkash($config) : new Nagad($config);
    }

    /** @return string payment page er URL */
    public static function start(Tenant $tenant, Plan $plan, string $gateway, int $months, float $amount): string
    {
        $payment = SubscriptionPayment::create(self::ids() + ['tenant_id' => $tenant->id, 'plan_id' => $plan->id, 'months' => $months, 'amount' => $amount,
            'method' => $gateway === 'bkash' ? 'bKash (online)' : 'Nagad (online)', 'gateway' => $gateway, 'status' => 'initiated']);
        try {
            // merchant account super admin er, tai callback shob somoy main site e
            $back = rtrim((string) config('app.url'), '/') . route('billing.callback', [$gateway, $payment->token], false);

            return self::driver($gateway)->create($payment, $back, $tenant->owner_phone ?: 'client' . $tenant->id);
        } catch (\Throwable $e) {
            Log::error('Subscription payment could not start', ['order' => $payment->order_id, 'error' => $e->getMessage()]);
            $payment->update(['status' => 'failed', 'note' => 'The payment page did not open.']);
            throw $e;
        }
    }

    /** @return array{token:string,order_id:string} */
    public static function ids(): array
    {
        return ['token' => Str::random(48), 'order_id' => 'SB' . now()->format('ymdHis') . Str::upper(Str::random(5))];
    }

    /** Gateway ke jiggesh kore taka asholei eseche kina; ashle meyad nijei bare */
    public static function settle(SubscriptionPayment $payment, bool $returned, bool $cancelled = false): SubscriptionPayment
    {
        return Cache::lock('subscription_payment:' . $payment->id, 90)->block(45, function () use ($payment, $returned, $cancelled) {
            $payment->refresh();
            if (! $payment->gateway || $payment->status === 'approved') {
                return $payment;
            }
            try {
                $result = self::driver($payment->gateway)->confirm($payment, $returned);
            } catch (\Throwable $e) {
                Log::warning('Subscription payment check failed', ['order' => $payment->order_id, 'error' => $e->getMessage()]);
                $result = ['state' => 'unknown'];
            }

            if ($result['state'] === 'paid') {
                self::approve($payment, 'Automatic', $result['trx']);
            } elseif ($payment->status === 'initiated' && (
                ($result['state'] === 'unpaid' && ($cancelled || $payment->created_at->lt(now()->subHour())))
                || $payment->created_at->lt(now()->subDay()))) {
                $payment->update(['status' => 'failed', 'note' => 'Not paid']);
            }

            return $payment->refresh();
        });
    }

    /** Taka diye browser bondho kore dile: pore page khulle nijei khoj ney (response pathanor pore) */
    public static function recheckLater(?int $tenantId = null): void
    {
        dispatch(function () use ($tenantId) {
            SubscriptionPayment::where('status', 'initiated')->when($tenantId, fn ($q) => $q->where('tenant_id', $tenantId))
                ->where('created_at', '<', now()->subMinutes(2))->orderBy('id')->limit(3)->get()
                ->each(function ($p) {
                    try {
                        self::settle($p, false);
                    } catch (\Throwable $e) {
                        Log::warning('Subscription recheck failed', ['order' => $p->order_id, 'error' => $e->getMessage()]);
                    }
                });
        })->afterResponse();
    }

    /** Admin panel er menu + reminder. Normal somoy kono query na; shesh 7 din e ekta chhoto query. */
    public static function notice(Request $request): ?array
    {
        $t = Tenancy::current();
        if (! $t || (int) $t->id === Tenancy::DEFAULT_ID || $request->routeIs('super.*') || $request->user()?->role !== 'admin') {
            return null;
        }
        $days = $t->daysLeft();
        $ended = $t->canRenew();
        $remind = $ended || ($days !== null && $days <= self::REMIND_DAYS);

        return [
            'days' => $days,
            'until' => $t->expires_at?->format('d M Y'),
            'ended' => $ended,
            'remind' => $remind,
            'waiting' => $remind && SubscriptionPayment::where('tenant_id', $t->id)->where('status', 'pending')->exists(),
        ];
    }
}
