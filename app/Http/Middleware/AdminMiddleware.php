<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminMiddleware
{
    /**
     * Manager ke shudhu ei route gulo-e dewa hoy (default = deny).
     * Admin shob kichu korte pare.
     */
    public const MANAGER_ROUTES = [
        'admin.dashboard',
        'admin.account.edit', 'admin.account.profile.update', 'admin.account.avatar.update',
        'admin.account.avatar.destroy', 'admin.account.password.update',
        'admin.bookings.index', 'admin.bookings.pending-count', 'admin.bookings.status',
        'admin.book-slot.create', 'admin.book-slot.store', 'admin.book-slot.check',
        'admin.dues.index', 'admin.dues.collect',
        'admin.shop.index', 'admin.shop.sell', 'admin.shop.purchase', 'admin.shop.collect',
        'admin.slots.index', 'admin.slots.update', 'admin.slots.bulk-status',
        'admin.closed-dates.index', 'admin.closed-dates.store', 'admin.closed-dates.destroy',
        'admin.gallery.index', 'admin.gallery.store', 'admin.gallery.update',
        'admin.reports.index', 'admin.reports.show',
        'admin.expenses.index', 'admin.expenses.store',
        'admin.income.index', 'admin.income.store',
        'admin.push.subscribe', 'admin.push.unsubscribe', 'admin.push.test',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $role = $user?->role;

        // Client er plan e feature na thakle URL likheo dhuka jay na
        abort_unless(\App\Support\Features::routeAllowed($request->route()?->getName()), 403, 'This feature is not in your plan.');

        if ($role === 'admin') {
            return $next($request);
        }

        if ($role === 'manager' && in_array($request->route()?->getName(), self::MANAGER_ROUTES, true)) {
            return $next($request);
        }

        abort(403);
    }
}
