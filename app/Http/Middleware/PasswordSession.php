<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Password bodlale onno shob device er login sathe sathe bondho.
 * User protita page e emnitei load hoy, tai login chhara visitor er jonno kono query lage na.
 */
class PasswordSession
{
    private const GUARDS = ['web', 'super'];

    public function handle(Request $request, Closure $next): Response
    {
        foreach (self::GUARDS as $guard) {
            // super admin client er panel dekhle client password bodlaleo ber kore dei na
            if ($guard === 'web' && $request->attributes->get('tenant_viewing')) {
                continue;
            }
            $user = Auth::guard($guard)->user();
            [$id, $mark] = $request->session()->get('pw_' . $guard, [null, null]);
            if ($user && $id === $user->getAuthIdentifier() && ! hash_equals((string) $mark, $this->mark($user))) {
                Auth::guard($guard)->logoutCurrentDevice();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
        }

        $response = $next($request);

        // je nije password bodlalo / ekhon login korlo tar login thake
        foreach (self::GUARDS as $guard) {
            if ($request->hasSession() && ($user = Auth::guard($guard)->user())) {
                $request->session()->put('pw_' . $guard, [$user->getAuthIdentifier(), $this->mark($user)]);
            }
        }

        return $response;
    }

    private function mark($user): string
    {
        return hash_hmac('sha256', (string) $user->getAuthPassword(), (string) config('app.key'));
    }
}
