<?php

namespace App\Http\Controllers\Super;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\TenantPayment;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function index()
    {
        $today = now()->toDateString();
        $month = now()->startOfMonth();

        // Ek query te shob count
        $rows = DB::table('tenants')->selectRaw(
            "plan_id, COUNT(*) total,
             SUM(CASE WHEN status = 'active' AND (expires_at IS NULL OR expires_at >= ?) THEN 1 ELSE 0 END) live,
             SUM(CASE WHEN status = 'suspended' THEN 1 ELSE 0 END) suspended,
             SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) fresh",
            [$today, $month]
        )->groupBy('plan_id')->get();
        $total = (int) $rows->sum('total');
        $live = (int) $rows->sum('live');
        $suspended = (int) $rows->sum('suspended');
        $names = Plan::cached();

        $client = fn ($t) => ['id' => $t->id, 'name' => $t->name, 'plan' => $names[$t->plan_id]['name'] ?? '', 'phone' => $t->owner_phone, 'expires_at' => $t->expires_at?->format('d M Y')];

        return Inertia::render('Super/Dashboard', [
            'stats' => [
                'total' => $total, 'live' => $live, 'suspended' => $suspended, 'expired' => $total - $live - $suspended,
                'fresh' => (int) $rows->sum('fresh'),
                'revenue' => (float) TenantPayment::where('created_at', '>=', $month)->sum('amount'),
            ],
            'plans' => collect($names)->map(fn ($p, $id) => ['id' => $id, 'name' => $p['name'], 'total' => (int) ($rows->firstWhere('plan_id', $id)->total ?? 0)])->values(),
            'expiring' => Tenant::where('status', 'active')->whereBetween('expires_at', [$today, now()->addDays(10)->toDateString()])
                ->orderBy('expires_at')->limit(8)->get()->map($client),
            'recent' => Tenant::orderByDesc('id')->limit(8)->get()->map($client),
        ]);
    }
}
