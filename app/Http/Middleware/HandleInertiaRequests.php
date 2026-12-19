<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user(),
            ],
            'flash' => fn () => [
                'success' => $request->session()->get('success'),
                'error'   => $request->session()->get('error'),
            ],
            'footer' => fn () => Setting::footerData(),
            'settings' => fn () => Setting::allCached(),
            // 🧾 booking er por voucher link er jonno (ekbar-i dekha jay)
            'voucher'  => fn () => $request->session()->get('voucher_code'),
            // 🔔 admin push notification er public key (shudhu login thakle)
            'vapidPublicKey' => fn () => $request->user() ? config('webpush.public_key') : null,
        ];
    }
}