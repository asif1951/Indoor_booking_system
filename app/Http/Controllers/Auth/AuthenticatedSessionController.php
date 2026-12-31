<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Auth/Login', [
            'canResetPassword' => Route::has('password.request'),
            // meyad shesh: login korle My Plan page e taka dewa jay
            'status' => session('status') ?? (\App\Support\Tenancy::current()?->canRenew()
                ? (\App\Support\Tenancy::current()->block_message ?: 'Your subscription has ended. Log in to renew it.') : null),
        ]);
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        // Admin role check
        if (! in_array($request->user()->role, ['admin', 'manager'], true)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()
                ->route('login')
                ->withErrors([
                    'email' => 'Admin ba Manager account diye login korun.',
                ]);
        }

        // ✅ /dashboard-এ redirect (Breeze default Dashboard)
        return redirect()->intended('/dashboard');
    }

    public function destroy(Request $request): RedirectResponse
    {
        // super admin client er panel dekhle logout = super admin e ferot
        if ($request->attributes->get('tenant_viewing')) {
            return redirect()->route('client-view.leave');
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}