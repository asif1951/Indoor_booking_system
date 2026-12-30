<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Ground;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;

class GroundController extends Controller
{
    public function index(Request $request)
    {
        $filters = [
            'search'   => trim((string) $request->input('search', '')),
            'status'   => in_array($request->input('status'), ['active', 'inactive'], true)
                ? $request->input('status') : '',
            'per_page' => in_array((int) $request->input('per_page'), [10, 20, 50], true)
                ? (int) $request->input('per_page') : 10,
        ];

        // ⚡ shudhu dorkari column select kori
        $grounds = Ground::select(['id', 'name', 'location', 'players', 'is_active', 'sort_order'])
            ->withCount('slots')
            ->when($filters['search'] !== '', function ($q) use ($filters) {
                $term = '%' . $filters['search'] . '%';
                $q->where(function ($w) use ($term) {
                    $w->where('name', 'like', $term)
                      ->orWhere('location', 'like', $term);
                });
            })
            ->when($filters['status'] === 'active', fn ($q) => $q->where('is_active', true))
            ->when($filters['status'] === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->paginate($filters['per_page'])
            ->withQueryString();

        // delete er por page khali hoye gele last page e pathai
        if ($grounds->isEmpty() && $grounds->currentPage() > 1) {
            return redirect()->route('admin.grounds.index', array_merge(
                $request->query(),
                ['page' => $grounds->lastPage()]
            ));
        }

        // ⚡ 3ta count query er bodole 1ta query
        $counts = Ground::selectRaw('COUNT(*) as total, SUM(is_active = 1) as active, SUM(is_active = 0) as inactive')
            ->first();

        return Inertia::render('Admin/Grounds/Index', [
            'grounds' => $grounds,
            'filters' => $filters,
            'stats'   => [
                'total'    => (int) ($counts->total ?? 0),
                'active'   => (int) ($counts->active ?? 0),
                'inactive' => (int) ($counts->inactive ?? 0),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'      => ['required', 'string', 'max:100', 'unique:grounds,name'],
            'location'  => ['required', 'string', 'max:255'],
            'players'   => ['required', 'string', 'max:30'],
            'is_active' => ['boolean'],
        ]);

        $max = \App\Support\Tenancy::limit('max_grounds');
        if ($max !== null && Ground::count() >= $max) {
            return back()->withErrors(['name' => "Your plan allows {$max} ground(s). Upgrade the plan to add more."]);
        }

        Ground::create($data + [
            'sort_order' => (Ground::max('sort_order') ?? 0) + 1,
        ]);

        // ⚡ public page e sathe sathe update dekhabe
        Cache::forget(\App\Support\Tenancy::key('home.grounds.v3'));

        return back()->with('success', 'Ground created.');
    }

    public function update(Request $request, Ground $ground)
    {
        $data = $request->validate([
            'name'      => ['required', 'string', 'max:100', 'unique:grounds,name,' . $ground->id],
            'location'  => ['sometimes', 'required', 'string', 'max:255'],
            'players'   => ['sometimes', 'required', 'string', 'max:30'],
            'is_active' => ['boolean'],
        ]);

        $ground->update($data);

        Cache::forget(\App\Support\Tenancy::key('home.grounds.v3'));

        return back()->with('success', 'Ground updated.');
    }

    public function destroy(Ground $ground)
    {
        // booking thakle delete kora jabe na, inactive kore dite hobe
        if ($ground->bookings()->exists()) {
            return back()->withErrors([
                'ground' => 'Ei ground e booking ache, delete kora jabe na. Inactive kore dao.',
            ]);
        }

        // slot gulo o sathe delete hobe (cascade)
        $ground->delete();

        Cache::forget(\App\Support\Tenancy::key('home.grounds.v3'));

        return back()->with('success', 'Ground deleted.');
    }
}