<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Payment</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 16px; font-family: system-ui, sans-serif; background: #f1f5f9; color: #0f172a; }
        .box { max-width: 420px; width: 100%; background: #fff; border-radius: 16px; padding: 28px; text-align: center; box-shadow: 0 10px 30px rgba(15,23,42,.08); }
        h1 { font-size: 20px; margin: 0 0 8px; }
        p { color: #475569; line-height: 1.6; margin: 0 0 12px; font-size: 14px; }
        a { display: inline-block; margin-top: 8px; padding: 11px 22px; border-radius: 10px; background: rgb({{ \App\Support\Theme::scale(\App\Support\Theme::current())[600] }}); color: #fff; text-decoration: none; font-weight: 700; font-size: 14px; }
        code { font-weight: 700; color: #0f172a; }
        @media (prefers-color-scheme: dark) { body { background: #0f172a; color: #f8fafc; } .box { background: #1e293b; } p { color: #cbd5e1; } code { color: #f8fafc; } }
    </style>
</head>
<body>
    <div class="box">
        @if ($payment->status === 'paid_unbooked')
            <h1>Payment received, slot not available</h1>
            <p>Your payment reached us, but the slot was taken before it completed. Please contact us for a new time or a refund.</p>
            <p>Transaction ID: <code>{{ $payment->trx_id }}</code></p>
        @elseif ($payment->status === 'failed')
            <h1>Payment not completed</h1>
            <p>No booking was made. You can try again.</p>
        @else
            <h1>Checking your payment</h1>
            <p>We could not confirm it yet. Refresh this page in a minute. If money left your account, keep your Transaction ID and contact us.</p>
            <p>Reference: <code>{{ $payment->order_id }}</code></p>
        @endif
        <a href="{{ url('/') }}">Back to booking</a>
    </div>
</body>
</html>
