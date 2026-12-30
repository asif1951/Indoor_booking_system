<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Forgot password — email e 6-digit code pathay (10 min valid, max 5 bar vul try).
 * Code database e save hoy na: hash kore cache e thake. Email registered kina bola hoy na (user enumeration nai).
 */
class PasswordResetCodeController extends Controller
{
    private const TTL_MINUTES = 10;
    private const MAX_TRIES   = 5;

    private function key(string $email): string
    {
        return 'pwreset:' . sha1(Str::lower($email));
    }

    private function hash(string $email, string $code): string
    {
        return hash_hmac('sha256', Str::lower($email) . '|' . $code, (string) config('app.key'));
    }

    public function create(): Response
    {
        return Inertia::render('Auth/ForgotPassword', ['status' => session('status'), 'sentEmail' => session('sent_email')]);
    }

    /** Step 1: code pathao */
    public function send(Request $request): RedirectResponse
    {
        $data  = $request->validate(['email' => ['required', 'string', 'email', 'max:190']]);
        $email = Str::lower(trim($data['email']));

        // ek email e 15 minute e max 3 ta code (email bombing atkay)
        $limitKey = \App\Support\Tenancy::key('pwreset-send:' . sha1($email));
        if (! RateLimiter::tooManyAttempts($limitKey, 3)) {
            RateLimiter::hit($limitKey, 15 * 60);

            $user = User::whereRaw('LOWER(email) = ?', [$email])->first();
            if ($user) {
                $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                Cache::put(\App\Support\Tenancy::key($this->key($email)), ['hash' => $this->hash($email, $code), 'tries' => 0], now()->addMinutes(self::TTL_MINUTES));

                $site = (string) (Setting::allCached()['site_name'] ?? config('app.name'));
                $name = $user->name;
                $min  = self::TTL_MINUTES;

                // response er por pathai (site fast thake, ar email ache kina timing e bojha jay na)
                dispatch(function () use ($email, $code, $site, $name, $min) {
                    try {
                        Mail::raw(
                            "Hello {$name},\n\nYour password reset code for {$site} is:\n\n    {$code}\n\n"
                            . "It is valid for {$min} minutes. If you did not request this, you can ignore this email — your password stays the same.\n",
                            fn ($m) => $m->to($email)->subject("{$site} — password reset code")
                        );
                    } catch (\Throwable $e) {
                        Log::warning('Password reset mail failed: ' . $e->getMessage());
                    }
                })->afterResponse();
            }
        }

        // shob somoy ekই reply
        return back()->with('status', 'If this email is registered, a 6-digit code has been sent. It is valid for ' . self::TTL_MINUTES . ' minutes.')
            ->with('sent_email', $email);
    }

    /** Step 2: code + notun password */
    public function reset(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email'    => ['required', 'string', 'email', 'max:190'],
            'code'     => ['required', 'digits:6'],
            'password' => ['required', 'string', 'confirmed', Password::min(10)->mixedCase()->numbers()],
        ]);
        $email = Str::lower(trim($data['email']));
        $key   = $this->key($email);
        $bad   = back()->withErrors(['code' => 'Invalid or expired code. Please request a new one.']);

        $entry = Cache::get(\App\Support\Tenancy::key($key));
        if (! $entry) {
            return $bad;
        }

        if (! hash_equals($entry['hash'], $this->hash($email, $data['code']))) {
            $entry['tries']++;
            if ($entry['tries'] >= self::MAX_TRIES) {
                Cache::forget(\App\Support\Tenancy::key($key));   // 5 bar vul — code bool, notun code lagbe
            } else {
                Cache::put(\App\Support\Tenancy::key($key), $entry, now()->addMinutes(self::TTL_MINUTES));
            }

            return $bad;
        }

        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();
        if (! $user) {
            Cache::forget(\App\Support\Tenancy::key($key));

            return $bad;
        }

        $user->forceFill([
            'password'       => Hash::make($data['password']),
            'remember_token' => Str::random(60),
        ])->save();

        Cache::forget(\App\Support\Tenancy::key($key));
        RateLimiter::clear(\App\Support\Tenancy::key('pwreset-send:' . sha1($email)));

        return redirect()->route('login')->with('status', 'Password changed successfully. Please log in with your new password.');
    }
}
