<?php

namespace App\Services\Gateways;

use App\Models\GatewayPayment;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/** bKash Tokenized Checkout (without agreement). v2 (official docs) ar purono v1.2.0-beta dui URL-i chole */
class Bkash extends Driver
{
    public const SANDBOX = 'https://tokenized.sandbox.bka.sh/v2/tokenized-checkout';

    private function base(): string
    {
        return rtrim($this->cred('base_url') ?: self::SANDBOX, '/');
    }

    private function legacy(): bool
    {
        return str_contains($this->base(), 'v1.2.0-beta');
    }

    private function path(string $name): string
    {
        $paths = $this->legacy()
            ? ['token' => 'tokenized/checkout/token/grant', 'create' => 'tokenized/checkout/create', 'execute' => 'tokenized/checkout/execute', 'query' => 'tokenized/checkout/payment/status']
            : ['token' => 'auth/grant-token', 'create' => 'payment/create', 'execute' => 'payment/execute', 'query' => 'query/payment'];

        return $this->base() . '/' . $paths[$name];
    }

    /** Token 1 ghonta chole, bKash ghontay 2 bar er beshi dey na, tai cache */
    public function token(): string
    {
        $key = 'bkash_token:' . md5($this->base() . $this->cred('app_key') . $this->cred('app_secret') . $this->cred('username') . $this->cred('password'));
        if ($token = Cache::get($key)) {
            return $token;
        }

        $res = $this->http()
            ->withHeaders(['username' => $this->cred('username'), 'password' => $this->cred('password')])
            ->post($this->path('token'), ['app_key' => $this->cred('app_key'), 'app_secret' => $this->cred('app_secret')]);
        $token = (string) $res->json('id_token');
        if ($token === '') {
            throw new RuntimeException('bKash login failed: ' . ($res->json('statusMessage') ?: $res->json('errorMessageEn') ?: 'HTTP ' . $res->status()));
        }
        Cache::put($key, $token, now()->addMinutes(50));

        return $token;
    }

    private function call(string $name, array $body): array
    {
        $res = $this->http()
            ->withHeaders(['Authorization' => $this->token(), 'X-App-Key' => $this->cred('app_key')])
            ->post($this->path($name), $body);

        return (array) $res->json();
    }

    private function ref(string $id): array
    {
        return [$this->legacy() ? 'paymentID' : 'paymentId' => $id];
    }

    public function create(GatewayPayment $payment, string $callbackUrl, string $phone): string
    {
        $res = $this->call('create', ($this->legacy() ? ['mode' => '0011'] : []) + [
            'payerReference'        => $phone,
            'callbackURL'           => $callbackUrl,
            'amount'                => number_format($payment->amount, 2, '.', ''),
            'currency'              => 'BDT',
            'intent'                => 'sale',
            'merchantInvoiceNumber' => $payment->order_id,
        ]);

        $id = (string) ($res['paymentId'] ?? $res['paymentID'] ?? '');
        $url = (string) ($res['bkashURL'] ?? '');
        if ($id === '' || ! str_starts_with($url, 'https://')) {
            throw new RuntimeException('bKash create failed: ' . ($res['errorMessageEn'] ?? $res['statusMessage'] ?? 'no payment url'));
        }
        $payment->update(['gateway_ref' => $id]);

        return $url;
    }

    public function confirm(GatewayPayment $payment, bool $execute): array
    {
        if (! $payment->gateway_ref) {
            return ['state' => 'unpaid'];
        }
        if ($execute) {
            try {
                $done = $this->read($payment, $this->call('execute', $this->ref($payment->gateway_ref)));
                if ($done['state'] === 'paid') {
                    return $done;
                }
            } catch (\Illuminate\Http\Client\ConnectionException $e) {
                // uttor ashe ni: niche query kore jene nei
            }
        }

        return $this->read($payment, $this->call('query', $this->ref($payment->gateway_ref)));
    }

    private function read(GatewayPayment $payment, array $res): array
    {
        $status = $res['transactionStatus'] ?? null;
        if ($status === 'Completed') {
            $trx = (string) ($res['trxId'] ?? $res['trxID'] ?? '');
            $invoice = $res['merchantInvoiceNumber'] ?? $res['merchantInvoice'] ?? $payment->order_id;
            $ok = $trx !== '' && $invoice === $payment->order_id && $this->sameAmount($res['amount'] ?? 0, $payment->amount);

            return $ok ? ['state' => 'paid', 'trx' => $trx] : ['state' => 'unknown'];
        }

        return ['state' => $status === null ? 'unknown' : 'unpaid'];
    }
}
