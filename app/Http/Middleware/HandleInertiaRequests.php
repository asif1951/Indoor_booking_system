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
            // SaaS: client er plan e ki ki ache (menu / section lukanor jonno; asol check backend e)
            'features' => fn () => \App\Support\Tenancy::features(),
            'superAdmin' => fn () => $request->routeIs('super.*') ? $request->user('super')?->only(['name', 'email']) : null,
            'clientView' => fn () => $request->attributes->get('tenant_viewing') ? \App\Support\Tenancy::current()->name : null,
            // Client er meyad: menu, 7 din er reminder (cache kora tenant row theke, barti query na)
            'subscription' => fn () => \App\Services\SubscriptionService::notice($request),
            // Super admin menu te koyta payment approve baki
            'waitingPayments' => fn () => $request->routeIs('super.*') && $request->user('super')
                ? \App\Models\SubscriptionPayment::where('status', 'pending')->count() : 0,
            'footer' => fn () => Setting::footerData(),
            'settings' => fn () => Setting::allCached(),
            // 🧾 booking er por voucher link er jonno (ekbar-i dekha jay)
            'voucher'  => fn () => $request->session()->get('voucher_code'),
            // 🔔 admin push notification er public key (shudhu login thakle)
            'vapidPublicKey' => fn () => $request->user() ? config('webpush.public_key') : null,
        ];
    }
}