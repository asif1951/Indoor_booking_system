<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Super admin panel shudhu central domain e; client er domain e 404 */
class SuperMiddleware
{
    public function handle(Request $request, Closure $next, string $mode = 'auth'): Response
    {
        abort_unless(Tenant::isCentral($request->getHost()), 404);

        $in = Auth::guard('super')->check();
        if ($mode === 'guest') {
            return $in ? redirect()->route('super.dashboard') : $next($request);
        }

        return $in ? $next($request) : redirect()->route('super.login');
    }
}
