<?php

namespace App\Http\Controllers\Super;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Support\Features;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class PlanController extends Controller
{
    public function index()
    {
        $counts = DB::table('tenants')->selectRaw('plan_id, COUNT(*) c')->groupBy('plan_id')->pluck('c', 'plan_id');

        return Inertia::render('Super/Plans', [
            'plans' => Plan::orderBy('id')->get()->map(fn ($p) => $p->only(['id', 'name', 'description', 'price_monthly', 'price_yearly', 'features', 'max_grounds', 'max_users'])
                + ['clients' => (int) ($counts[$p->id] ?? 0)]),
            'features' => collect(Features::ALL)->map(fn ($f, $key) => ['key' => $key, 'label' => $f[0], 'hint' => $f[1]])->values(),
        ]);
    }

    public function update(Request $request, Plan $plan)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('plans', 'name')->ignore($plan->id)],
            'description' => ['nullable', 'string', 'max:200'],
            'price_monthly' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'price_yearly' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'max_grounds' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'max_users' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'features' => ['present', 'array'],
            'features.*' => [Rule::in(array_keys(Features::ALL))],
        ]);
        $data['features'] = array_values(array_unique($data['features']));
        $plan->update($data);

        return back()->with('success', $plan->name . ' plan saved. All its clients are updated.');
    }
}
