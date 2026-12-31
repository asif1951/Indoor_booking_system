<?php

namespace App\Http\Controllers\Super;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class AuthController extends Controller
{
    public function create()
    {
        return Inertia::render('Super/Login');
    }

    public function store(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:190'], 'password' => ['required', 'string', 'max:200']]);
        $key = 'super-login:' . sha1(Str::lower($data['email']) . '|' . $request->ip());
        $ipKey = 'super-login-ip:' . $request->ip();
        if (RateLimiter::tooManyAttempts($ipKey, 15)) {
            $key = $ipKey;
        }
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Too many tries. Please wait ' . RateLimiter::availableIn($key) . ' seconds.']);
        }
        if (! Auth::guard('super')->attempt(['email' => Str::lower($data['email']), 'password' => $data['password']])) {
            RateLimiter::hit($key, 300);
            RateLimiter::hit($ipKey, 3600);
            throw ValidationException::withMessages(['email' => 'The email or password is not correct.']);
        }
        RateLimiter::clear($key);
        $request->session()->regenerate();

        return redirect()->route('super.dashboard');
    }

    public function destroy(Request $request)
    {
        Auth::guard('super')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('super.login');
    }

    public function account()
    {
        return Inertia::render('Super/Account');
    }

    public function updateAccount(Request $request)
    {
        $me = Auth::guard('super')->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'lowercase', 'email', 'max:190', Rule::unique('super_admins', 'email')->ignore($me->id)],
            'current_password' => ['required', 'string'],
            'password' => ['nullable', 'confirmed', Password::min(10)->mixedCase()->numbers()],
        ]);
        if (! Hash::check($data['current_password'], $me->password)) {
            throw ValidationException::withMessages(['current_password' => 'The current password is not correct.']);
        }
        $me->fill(['name' => $data['name'], 'email' => $data['email']]);
        if (! empty($data['password'])) {
            $me->password = $data['password'];
        }
        $me->save();

        return back()->with('success', 'Account saved.');
    }
}
