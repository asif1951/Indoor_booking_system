<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Support\Tenancy;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Domain dekhe client chine. Session er pore, auth / route binding er age chole. */
class ResolveTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $host = $request->getHost();
        $tenant = Tenant::forHost($host);
        abort_if(! $tenant, 404);

        // Purono link: ei page er notun link e pathai
        if ($to = $tenant->movedHost($host)) {
            $url = $request->getScheme() . '://' . $to . (in_array($request->getPort(), [80, 443], true) ? '' : ':' . $request->getPort()) . $request->getRequestUri();
            if ($request->header('X-Inertia')) {
                return response('', 409)->header('X-Inertia-Location', $url);
            }

            // no-store: link pore abar purono tate ferale browser jeno loop na kore
            return redirect()->away($url, $request->isMethodSafe() ? 301 : 308)->header('Cache-Control', 'no-store');
        }

        // Super admin "Open panel" diye client er panel dekhche
        $viewing = false;
        if (Tenant::isCentral($host) && ($id = $request->session()->get('tenant_view')) && Auth::guard('super')->check()) {
            if ($client = Tenant::lookup('id', (string) $id)) {
                $tenant = $client;
                $viewing = true;
            }
        }

        Tenancy::set($tenant);
        $request->attributes->set('tenant_viewing', $viewing);

        if (! $viewing && ! $tenant->isLive() && ! $request->routeIs('super.*', 'pay.callback', 'voucher.show')) {
            // Taka baki / meyad shesh: owner login kore shudhu My Plan page e dhuke renew korte pare
            if ($tenant->canRenew()) {
                if ($request->routeIs('login', 'login.store', 'password.*', 'logout', 'admin.plan.*')) {
                    return $next($request);
                }
                if ($request->routeIs('dashboard', 'admin.*') && (! $request->expectsJson() || $request->header('X-Inertia'))
                    && Auth::guard('web')->user()?->role === 'admin') {
                    return redirect()->route('admin.plan.index', [], $request->isMethodSafe() ? 302 : 303);
                }
            }

            // pay.callback: block er age shuru kora bKash / Nagad payment jeno jhule na thake
            return $request->expectsJson() && ! $request->header('X-Inertia')
                ? response()->json(['message' => 'This site is not available right now.'], 503)
                : response()->view('site-unavailable', ['tenant' => $tenant, 'owner' => $this->isOwner($request)], 503);
        }

        return $next($request);
    }

    /** Block er karon shudhu client er nijer lok dekhe (login kora, ba login page e), customer na */
    private function isOwner(Request $request): bool
    {
        $login = config('app.admin_login_path');

        return $request->is($login, $login . '/*') || Auth::guard('web')->check();
    }
}
