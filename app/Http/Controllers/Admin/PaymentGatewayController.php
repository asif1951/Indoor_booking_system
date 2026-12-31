<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GatewayPayment;
use App\Models\PaymentGateway;
use App\Services\Gateways\GatewayConfig;
use Illuminate\Http\Request;

class PaymentGatewayController extends Controller
{
    /** Settings page er jonno: secret kokhono browser e jay na, shudhu "save ache" janay */
    public static function summary(): array
    {
        return [
            'config' => GatewayConfig::summary(PaymentGateway::all()),
            'problems' => GatewayPayment::where('status', 'paid_unbooked')->latest()->limit(20)
                ->get(['gateway', 'order_id', 'trx_id', 'amount', 'voucher_code', 'created_at']),
        ];
    }

    public function update(Request $request, string $gateway)
    {
        abort_unless(isset(PaymentGateway::FIELDS[$gateway]), 404);
        abort_unless($request->user()->role === 'admin', 403);

        GatewayConfig::save($request, $gateway, PaymentGateway::firstOrNew(['gateway' => $gateway]));

        return back()->with('success', ucfirst($gateway === 'bkash' ? 'bKash' : 'nagad') . ' gateway saved.');
    }
}
