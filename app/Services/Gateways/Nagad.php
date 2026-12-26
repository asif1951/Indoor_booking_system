<?php

namespace App\Services\Gateways;

use App\Models\GatewayPayment;
use RuntimeException;

/** Nagad checkout: initialize -> complete -> (customer pays) -> verify */
class Nagad extends Driver
{
    private function base(): string
    {
        return $this->config->sandbox
            ? 'http://sandbox.mynagad.com:10080/remote-payment-gateway-1.0/api/dfs'
            : 'https://api.mynagad.com/api/dfs';
    }

    protected function http(): \Illuminate\Http\Client\PendingRequest
    {
        return parent::http()->withHeaders([
            'X-KM-Api-Version' => 'v-0.2.0',
            'X-KM-Client-Type' => 'PC_WEB',
            'X-KM-IP-V4'       => request()->ip() ?: '127.0.0.1',
        ]);
    }

    /** Portal theke copy kora key (header chhara) o chole */
    public static function pem(string $key, bool $private): string
    {
        $key = trim($key);
        if ($key === '' || str_contains($key, 'BEGIN')) {
            return $key;
        }
        $label = $private ? 'PRIVATE KEY' : 'PUBLIC KEY';

        return "-----BEGIN {$label}-----\n" . chunk_split(preg_replace('/\s+/', '', $key), 64, "\n") . "-----END {$label}-----\n";
    }

    private function seal(array $data): array
    {
        $plain = json_encode($data, JSON_UNESCAPED_SLASHES);
        if (! openssl_public_encrypt($plain, $sealed, self::pem($this->cred('public_key'), false), OPENSSL_PKCS1_PADDING)
            || ! openssl_sign($plain, $signature, self::pem($this->cred('private_key'), true), OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Nagad keys are not valid.');
        }

        return ['sensitiveData' => base64_encode($sealed), 'signature' => base64_encode($signature)];
    }

    private function open(string $sealed): array
    {
        if (! openssl_private_decrypt((string) base64_decode($sealed), $plain, self::pem($this->cred('private_key'), true), OPENSSL_PKCS1_PADDING)) {
            throw new RuntimeException('Nagad response could not be read.');
        }

        return (array) json_decode($plain, true);
    }

    public function create(GatewayPayment $payment, string $callbackUrl, string $phone): string
    {
        $merchant = $this->cred('merchant_id');
        $time = now('Asia/Dhaka')->format('YmdHis');

        $res = $this->http()->post("{$this->base()}/check-out/initialize/{$merchant}/{$payment->order_id}", [
            'accountNumber' => $this->cred('merchant_number'),
            'dateTime'      => $time,
        ] + $this->seal(['merchantId' => $merchant, 'datetime' => $time, 'orderId' => $payment->order_id, 'challenge' => bin2hex(random_bytes(20))]));
        if (! $res->json('sensitiveData')) {
            throw new RuntimeException('Nagad start failed: ' . ($res->json('message') ?: 'HTTP ' . $res->status()));
        }
        $init = $this->open($res->json('sensitiveData'));
        $ref = (string) ($init['paymentReferenceId'] ?? '');

        $done = $this->http()->post("{$this->base()}/check-out/complete/{$ref}", $this->seal([
            'merchantId'   => $merchant,
            'orderId'      => $payment->order_id,
            'amount'       => number_format($payment->amount, 2, '.', ''),
            'currencyCode' => '050',
            'challenge'    => $init['challenge'] ?? '',
        ]) + ['merchantCallbackURL' => $callbackUrl]);
        $url = (string) $done->json('callBackUrl');
        if ($ref === '' || $done->json('status') !== 'Success' || ! preg_match('#^https?://#', $url)) {
            throw new RuntimeException('Nagad start failed: ' . ($done->json('message') ?: 'no payment url'));
        }
        $payment->update(['gateway_ref' => $ref]);

        return $url;
    }

    public function confirm(GatewayPayment $payment, bool $execute): array
    {
        if (! $payment->gateway_ref) {
            return ['state' => 'unpaid'];
        }
        $res = (array) $this->http()->get("{$this->base()}/verify/payment/{$payment->gateway_ref}")->json();
        $status = $res['status'] ?? null;
        if ($status === 'Success') {
            $ok = ($res['merchantId'] ?? null) === $this->cred('merchant_id')
                && ($res['orderId'] ?? null) === $payment->order_id
                && $this->sameAmount($res['amount'] ?? 0, $payment->amount)
                && ! empty($res['issuerPaymentRefNo']);

            return $ok ? ['state' => 'paid', 'trx' => (string) $res['issuerPaymentRefNo']] : ['state' => 'unknown'];
        }

        return ['state' => $status === null ? 'unknown' : 'unpaid'];
    }
}
