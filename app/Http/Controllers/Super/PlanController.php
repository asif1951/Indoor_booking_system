<?php

namespace App\Http\Controllers\Super;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\TenantPayment;
use App\Support\Features;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class PlanController extends Controller
{
    private const PER_PAGE = 9;

    public function index(Request $request)
    {
        $f = [
            'search' => mb_substr(trim((string) $request->query('search', '')), 0, 60),
            'status' => in_array($request->query('status'), ['on', 'off'], true) ? $request->query('status') : '',
        ];
        $like = '%' . addcslashes($f['search'], '%_\\') . '%';

        $page = Plan::query()
            ->when($f['search'] !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('description', 'like', $like)))
            ->when($f['status'], fn ($q, $v) => $q->where('is_active', $v === 'on'))
            ->orderBy('price_monthly')->orderBy('id')->paginate(self::PER_PAGE)->withQueryString();

        $ids = $page->getCollection()->pluck('id');
        $clients = Tenant::whereIn('plan_id', $ids)->selectRaw('plan_id, COUNT(*) c')->groupBy('plan_id')->pluck('c', 'plan_id');
        $paid = TenantPayment::whereIn('plan_id', $ids)->distinct()->pluck('plan_id')->flip();

        return Inertia::render('Super/Plans', [
            'filters' => $f,
            'plans' => $page->through(fn ($p) => $p->only(['id', 'name', 'description', 'price_monthly', 'price_yearly', 'features', 'max_grounds', 'max_users', 'is_active']) + [
                'clients' => (int) ($clients[$p->id] ?? 0),
                'can_delete' => ! isset($clients[$p->id]) && ! isset($paid[$p->id]),
            ]),
            'features' => collect(Features::ALL)->map(fn ($f, $key) => ['key' => $key, 'label' => $f[0], 'hint' => $f[1]])->values(),
        ]);
    }

    private function validated(Request $request, ?Plan $plan = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('plans', 'name')->ignore($plan?->id)],
            'description' => ['nullable', 'string', 'max:200'],
            'price_monthly' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'price_yearly' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'max_grounds' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'max_users' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'features' => ['present', 'array'],
            'features.*' => [Rule::in(array_keys(Features::ALL))],
        ]);
        $data['features'] = array_values(array_unique($data['features']));

        return $data;
    }

    public function store(Request $request)
    {
        $plan = Plan::create($this->validated($request) + ['is_active' => true]);

        return back()->with('success', $plan->name . ' plan created.');
    }

    public function update(Request $request, Plan $plan)
    {
        $plan->update($this->validated($request, $plan));

        return back()->with('success', $plan->name . ' plan saved. All its clients are updated.');
    }

    /** Off = notun client ke dewa jabe na; je client gulo ache tader kichu bodlay na */
    public function toggle(Plan $plan)
    {
        $plan->update(['is_active' => ! $plan->is_active]);

        return back()->with('success', $plan->name . ($plan->is_active ? ' plan is on.' : ' plan is off. Its current clients keep it.'));
    }

    public function destroy(Plan $plan)
    {
        $done = DB::transaction(function () use ($plan) {
            Plan::whereKey($plan->id)->lockForUpdate()->first();
            // payment history te plan er naam lage, tai byabohar howa plan muche na
            if (Tenant::where('plan_id', $plan->id)->exists() || TenantPayment::where('plan_id', $plan->id)->exists()) {
                return false;
            }

            return (bool) $plan->delete();
        });

        return $done
            ? back()->with('success', $plan->name . ' plan deleted.')
            : back()->with('error', $plan->name . ' has clients or payments, so it cannot be deleted. Turn it off instead.');
    }
}
