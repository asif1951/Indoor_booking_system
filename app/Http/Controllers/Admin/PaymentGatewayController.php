<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GatewayPayment;
use App\Models\PaymentGateway;
use App\Services\Gateways\Bkash;
use App\Services\Gateways\Nagad;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PaymentGatewayController extends Controller
{
    /** Settings page er jonno: secret kokhono browser e jay na, shudhu "save ache" janay */
    public static function summary(): array
    {
        $rows = PaymentGateway::all()->keyBy('gateway');

        return [
            'config' => collect(PaymentGateway::FIELDS)->map(function ($fields, $g) use ($rows) {
                $saved = $rows->get($g)?->credentials ?? [];

                return [
                    'enabled'  => (bool) $rows->get($g)?->enabled,
                    'sandbox'  => $rows->get($g)?->sandbox ?? true,
                    'saved'    => array_values(array_filter($fields, fn ($f) => ($saved[$f] ?? '') !== '')),
                    'base_url' => $saved['base_url'] ?? '',
                ];
            })->all(),
            'problems' => GatewayPayment::where('status', 'paid_unbooked')->latest()->limit(20)
                ->get(['gateway', 'order_id', 'trx_id', 'amount', 'voucher_code', 'created_at']),
        ];
    }

    public function update(Request $request, string $gateway)
    {
        abort_unless(isset(PaymentGateway::FIELDS[$gateway]), 404);
        abort_unless($request->user()->role === 'admin', 403);

        $rules = ['enabled' => ['required', 'boolean'], 'sandbox' => ['required', 'boolean']];
        foreach (PaymentGateway::FIELDS[$gateway] as $f) {
            $rules[$f] = ['nullable', 'string', 'max:5000'];
        }
        $data = $request->validate($rules);

        $row = PaymentGateway::firstOrNew(['gateway' => $gateway]);
        $cred = $row->credentials ?? [];
        foreach (PaymentGateway::FIELDS[$gateway] as $f) {
            // faka = ager ta thakbe (base_url chhara, seta muche fela jay)
            $value = trim((string) ($data[$f] ?? ''));
            if ($value !== '' || $f === 'base_url') {
                $cred[$f] = $value;
            }
        }

        $errors = [];
        $url = $cred['base_url'] ?? '';
        if ($url !== '' && ! preg_match('#^https://([a-z0-9-]+\.)*(bka\.sh|bkash\.com)(/[^?\s]*)?$#i', $url)) {
            $errors['base_url'] = 'Use the https address bKash gave you (ending in bka.sh or bkash.com).';
        }
        if ($data['enabled']) {
            foreach (PaymentGateway::FIELDS[$gateway] as $f) {
                if ($f !== 'base_url' && ($cred[$f] ?? '') === '') {
                    $errors[$f] = 'Required to turn this on.';
                }
            }
            if ($gateway === 'bkash' && ! $data['sandbox'] && $url === '') {
                $errors['base_url'] = 'Required for live payments. bKash sends it with your live keys.';
            }
            if ($gateway === 'nagad') {
                if (! empty($cred['private_key']) && ! openssl_pkey_get_private(Nagad::pem($cred['private_key'], true))) {
                    $errors['private_key'] = 'This private key is not valid.';
                }
                if (! empty($cred['public_key']) && ! openssl_pkey_get_public(Nagad::pem($cred['public_key'], false))) {
                    $errors['public_key'] = 'This public key is not valid.';
                }
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $row->fill(['enabled' => $data['enabled'], 'sandbox' => $data['sandbox'], 'credentials' => $cred]);

        // bKash: chalu korar age login kore dekhe nei
        if ($gateway === 'bkash' && $data['enabled']) {
            try {
                (new Bkash($row))->token();
            } catch (\Throwable $e) {
                throw ValidationException::withMessages(['enabled' => mb_substr($e->getMessage(), 0, 200)]);
            }
        }
        $row->save();

        return back()->with('success', ucfirst($gateway === 'bkash' ? 'bKash' : 'nagad') . ' gateway saved.');
    }
}
