<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Ground;
use Illuminate\Http\Request;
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

        $grounds = Ground::withCount('slots')
            ->when($filters['search'] !== '', fn ($q) => $q->where('name', 'like', '%' . $filters['search'] . '%'))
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

        return Inertia::render('Admin/Grounds/Index', [
            'grounds' => $grounds,
            'filters' => $filters,
            'stats'   => [
                'total'    => Ground::count(),
                'active'   => Ground::where('is_active', true)->count(),
                'inactive' => Ground::where('is_active', false)->count(),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:grounds,name'],
            'is_active' => ['boolean'],
        ]);

        Ground::create($data + [
            'sort_order' => (Ground::max('sort_order') ?? 0) + 1,
        ]);

        return back()->with('success', 'Ground created.');
    }

    public function update(Request $request, Ground $ground)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:grounds,name,' . $ground->id],
            'is_active' => ['boolean'],
        ]);

        $ground->update($data);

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

        return back()->with('success', 'Ground deleted.');
    }
}