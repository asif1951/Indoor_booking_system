<?php

namespace App\Services\Gateways;

use App\Models\GatewayPayment;
use App\Models\PaymentGateway;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

abstract class Driver
{
    public function __construct(protected PaymentGateway $config) {}

    /** Payment shuru: customer ke je URL e pathate hobe seta return kore, gateway_ref set kore */
    abstract public function create(GatewayPayment $payment, string $callbackUrl, string $phone): string;

    /**
     * Gateway ke jiggesh kore taka asholei eseche kina.
     * $execute = customer success niye fire eseche (bKash e tokhon taka kate).
     *
     * @return array{state: 'paid'|'unpaid'|'unknown', trx?: string}
     */
    abstract public function confirm(GatewayPayment $payment, bool $execute): array;

    protected function http(): PendingRequest
    {
        return Http::acceptJson()->asJson()->connectTimeout(10)->timeout(30);
    }

    protected function cred(string $key): string
    {
        return trim((string) ($this->config->credentials[$key] ?? ''));
    }

    protected function sameAmount($a, $b): bool
    {
        return number_format((float) $a, 2, '.', '') === number_format((float) $b, 2, '.', '');
    }
}
