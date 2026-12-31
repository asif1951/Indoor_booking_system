{{-- Shudhu amader nijer script cholbe. Header er bodole ekhane: LiteSpeed .htaccess er CSP header diye PHP er ta dheke dey --}}
@unless (\Illuminate\Support\Facades\Vite::isRunningHot())
<meta http-equiv="Content-Security-Policy" content="script-src 'self' 'nonce-{{ \Illuminate\Support\Facades\Vite::cspNonce() }}'">
@endunless
