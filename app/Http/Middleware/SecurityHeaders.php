<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();
        $response = $next($request);

        // Shudhu amader nijer script cholbe; keu page e script dhukaleo browser chalabe na
        if (! Vite::isRunningHot() && str_starts_with((string) $response->headers->get('Content-Type', 'text/html'), 'text/html')) {
            $response->headers->set('Content-Security-Policy', "script-src 'self' 'nonce-{$nonce}'");
        }

        // HTTPS ke 1 bochhor er jonno force (browser nijei http -> https kore nibe)
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        // Login kora user er page (admin / manager) browser e cache hobe na:
        // logout er por Back dile gopon data dekha jabe na.
        if ($request->user()) {
            $response->headers->set('Cache-Control', 'no-store, private, max-age=0');
            $response->headers->set('Pragma', 'no-cache');
        }

        // Admin / login page Google e index hobe na
        if ($request->is('admin', 'admin/*', 'voucher/*')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
