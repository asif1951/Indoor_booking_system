<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Ground;
use App\Models\ManageSports;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ManageSportsController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'search'   => ['nullable', 'string', 'max:100'],
            'status'   => ['nullable', 'in:active,inactive'],
            'ground'   => ['nullable', 'integer', 'exists:grounds,id'],
            'per_page' => ['nullable', 'integer', 'in:10,25,50'],
        ]);

        $perPage = (int) ($filters['per_page'] ?? 10);

        $sports = ManageSports::query()
            ->with('ground:id,name')
            ->when($filters['search'] ?? null, function ($query, $search) {
                // % ar _ ke normal character hishebe search korar jonno escape kora
                $term = '%' . addcslashes($search, '%_\\') . '%';

                $query->where(function ($q) use ($term) {
                    $q->where('name', 'like', $term)
                      ->orWhere('description', 'like', $term);
                });
            })
            ->when($filters['status'] ?? null, function ($query, $status) {
                $query->where('is_active', $status === 'active');
            })
            ->when($filters['ground'] ?? null, function ($query, $groundId) {
                $query->where('ground_id', $groundId);
            })
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();

        // Last page er sob item delete hole, shesh valid page e pathiye dao
        if ($sports->isEmpty() && $sports->currentPage() > 1) {
            $request->session()->reflash();

            return redirect()->route('admin.manage-sports.index', array_merge(
                $request->query(),
                ['page' => $sports->lastPage()]
            ));
        }

        // Stats filter-er upor depend kore na: shob shomoy pura table er count
        $counts = ManageSports::query()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('COALESCE(SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END), 0) as active')
            ->selectRaw('COALESCE(SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END), 0) as inactive')
            ->first();

        $grounds = Ground::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'is_active']);

        return Inertia::render('ManageSports/Index', [
            'sports'  => $sports,
            'grounds' => $grounds,
            'filters' => [
                'search'   => $filters['search'] ?? '',
                'status'   => $filters['status'] ?? '',
                'ground'   => $filters['ground'] ?? '',
                'per_page' => $perPage,
            ],
            'stats' => [
                'total'    => (int) $counts->total,
                'active'   => (int) $counts->active,
                'inactive' => (int) $counts->inactive,
            ],
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'ground_id'   => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('grounds', 'id')->where('is_active', true)],
            'name'        => ['required', 'string', 'max:255', 'unique:manage_sports,name'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active'   => ['boolean'],
        ]);

        ManageSports::create($data);

        return back()->with('success', 'Sport created successfully.');
    }

    public function update(Request $request, ManageSports $manageSport)
    {
        $data = $request->validate([
            'ground_id'   => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('grounds', 'id')
                ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $manageSport->ground_id))],
            'name'        => ['required', 'string', 'max:255', 'unique:manage_sports,name,' . $manageSport->id],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active'   => ['boolean'],
        ]);

        $manageSport->update($data);

        return back()->with('success', 'Sport updated successfully.');
    }

    public function destroy(ManageSports $manageSport)
    {
        // Slot assign kora thakle delete kora jabe na
        if ($manageSport->slots()->exists()) {
            return back()->with('error', 'This sport has slots assigned. Please remove or reassign them first.');
        }

        $manageSport->delete();

        return back()->with('success', 'Sport deleted successfully.');
    }
}