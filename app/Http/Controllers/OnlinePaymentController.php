<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Admin\BookingController;
use App\Models\GatewayPayment;
use App\Models\PaymentGateway;
use App\Services\OnlinePaymentService;
use App\Services\SlotHoldService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OnlinePaymentController extends Controller
{
    public function __construct(private OnlinePaymentService $payments) {}

    public function start(Request $request)
    {
        $gateway = (string) $request->input('payment_method');
        if (! in_array($gateway, PaymentGateway::active(), true)) {
            throw ValidationException::withMessages(['payment_method' => 'Online payment is not available for this method.']);
        }

        $holds = app(SlotHoldService::class);
        $token = (string) $request->input('hold_token', '');
        $date = (string) $request->input('date', '');
        $ids = array_map('intval', array_filter((array) $request->input('slot_ids', [])));
        if ($ids && $holds->isHeldByOther($date, $ids, $token)) {
            throw ValidationException::withMessages(['slot_id' => 'Someone else is booking this slot right now. Please pick another time.']);
        }

        // ager moto shob check + pending booking (price server theke)
        $request->attributes->set('gateway', $gateway);
        app(BookingController::class)->store($request);
        $made = $request->attributes->get('gateway_booking');

        $payment = GatewayPayment::create([
            'token'        => Str::random(48),
            'gateway'      => $gateway,
            'order_id'     => 'IB' . now()->format('ymdHis') . Str::upper(Str::random(5)),
            'amount'       => $made['amount'],
            'booking_ids'  => $made['ids'],
            'voucher_code' => $made['code'],
        ]);

        try {
            $url = $this->payments->driver($gateway)->create(
                $payment,
                route('pay.callback', [$gateway, $payment->token]),
                (string) $request->input('phone'),
            );
        } catch (\Throwable $e) {
            Log::error('Gateway create failed', ['order' => $payment->order_id, 'error' => $e->getMessage()]);
            $this->payments->release($payment, $e->getMessage());
            throw ValidationException::withMessages(['message' => 'Could not open the payment page. Please try again or contact us.']);
        }

        if ($token !== '') {
            $holds->release($date, $token);
        }

        return response()->json(['url' => $url]);
    }

    /** Gateway theke customer ekhane fire ashe. Query te ja-i thakuk, server nije verify kore */
    public function callback(Request $request, string $gateway, string $token)
    {
        $payment = GatewayPayment::where('token', $token)->where('gateway', $gateway)->firstOrFail();
        $status = strtolower((string) $request->query('status'));
        $success = $status === 'success';

        $payment = $this->payments->settle($payment, $success, ! $success, in_array($status, ['cancel', 'failure', 'aborted'], true));

        if ($payment->status === 'booked') {
            return redirect()->route('voucher.show', $payment->voucher_code);
        }

        return response()->view('payment-result', ['payment' => $payment]);
    }
}
