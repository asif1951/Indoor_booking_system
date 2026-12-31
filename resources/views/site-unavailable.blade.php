<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $tenant->name }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 16px; font-family: system-ui, sans-serif; background: #f1f5f9; color: #0f172a; }
        main { max-width: 420px; width: 100%; box-sizing: border-box; background: #fff; border-radius: 16px; padding: 32px; text-align: center; }
        h1 { font-size: 20px; margin: 0 0 8px; } p { color: #475569; line-height: 1.6; margin: 0; font-size: 14px; }
        .msg { margin-top: 16px; padding: 12px 14px; border-radius: 10px; background: #fef3c7; color: #78350f; text-align: left; overflow-wrap: anywhere; }
        @media (prefers-color-scheme: dark) { body { background: #0f172a; color: #f8fafc; } main { background: #1e293b; } p { color: #cbd5e1; } .msg { background: #451a03; color: #fde68a; } }
    </style>
</head>
<body><main>
    <h1>{{ $tenant->name }}</h1>
    @if ($owner && $tenant->isBlocked())
        <p>This account is blocked, so the website and admin panel are not available. Your data is safe.</p>
        @if ($tenant->block_message)<p class="msg">{{ $tenant->block_message }}</p>@endif
        <p style="margin-top:16px">Please contact your service provider to turn it on again.</p>
    @elseif ($owner)
        <p>Your subscription has ended. Your data is safe. Please contact your service provider to renew it.</p>
    @else
        <p>This site is not available right now. Please try again later.</p>
    @endif
</main></body>
</html>
