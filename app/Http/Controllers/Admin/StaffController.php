<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Staff;
use Illuminate\Http\Request;
use Inertia\Inertia;

class StaffController extends Controller
{
    public function index(Request $request)
    {
        // Salary range (negative / non-numeric value ignore hobe)
        $minSalary = $this->parseAmount($request->query('min_salary'));
        $maxSalary = $this->parseAmount($request->query('max_salary'));

        // Min > Max hole ulte nei
        if ($minSalary !== null && $maxSalary !== null && $minSalary > $maxSalary) {
            [$minSalary, $maxSalary] = [$maxSalary, $minSalary];
        }

        $filters = [
            'search'     => trim((string) $request->query('search', '')),
            'status'     => in_array($request->query('status'), ['active', 'inactive'], true)
                ? $request->query('status')
                : 'all',
            'min_salary' => $minSalary ?? '',
            'max_salary' => $maxSalary ?? '',
            'sort'       => in_array($request->query('sort'), ['name', 'salary_high', 'salary_low'], true)
                ? $request->query('sort')
                : 'newest',
            'per_page'   => in_array((int) $request->query('per_page'), [10, 25, 50], true)
                ? (int) $request->query('per_page')
                : 10,
        ];

        $query = Staff::query()
            ->when($filters['search'] !== '', function ($q) use ($filters) {
                $term = '%' . $filters['search'] . '%';

                $q->where(function ($w) use ($term) {
                    $w->where('name', 'like', $term)
                        ->orWhere('designation', 'like', $term)
                        ->orWhere('phone', 'like', $term);
                });
            })
            ->when($filters['status'] === 'active', fn ($q) => $q->where('is_active', true))
            ->when($filters['status'] === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($minSalary !== null, fn ($q) => $q->where('salary', '>=', $minSalary))
            ->when($maxSalary !== null, fn ($q) => $q->where('salary', '<=', $maxSalary));

        match ($filters['sort']) {
            'name'        => $query->orderBy('name')->orderBy('id'),
            'salary_high' => $query->orderByDesc('salary')->orderBy('id'),
            'salary_low'  => $query->orderBy('salary')->orderBy('id'),
            default       => $query->orderByDesc('id'),
        };

        $staff = $query->paginate($filters['per_page'])->withQueryString();

        // Last item delete korle page khali hoye jay, tokhon last valid page e pathai
        if ($staff->isEmpty() && $staff->currentPage() > 1) {
            return redirect()->route('admin.staff.index', array_merge(
                $request->query(),
                ['page' => $staff->lastPage()]
            ));
        }

        $activeCount = Staff::where('is_active', true)->count();
        $totalCount  = Staff::count();

        return Inertia::render('Admin/Staff/Index', [
            'staff'   => $staff,
            'filters' => $filters,
            'stats'   => [
                'total'       => $totalCount,
                'active'      => $activeCount,
                'inactive'    => $totalCount - $activeCount,
                'totalSalary' => (float) Staff::where('is_active', true)->sum('salary'),
            ],
        ]);
    }

    public function store(Request $request)
    {
        Staff::create($this->validated($request));

        return back()->with('success', 'Staff added successfully.');
    }

    public function update(Request $request, Staff $staff)
    {
        $staff->update($this->validated($request));

        return back()->with('success', 'Staff updated successfully.');
    }

    public function destroy(Staff $staff)
    {
        $staff->delete();

        return back()->with('success', 'Staff deleted successfully.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name'         => 'required|string|max:255',
            'designation'  => 'required|string|max:255',
            'phone'        => 'nullable|string|max:30',
            'salary'       => 'required|numeric|min:0',
            'joining_date' => 'nullable|date',
            'is_active'    => 'boolean',
        ]);

        // Date faka thakle aj-ker date boshbe
        $data['joining_date'] = $data['joining_date'] ?? now()->toDateString();

        return $data;
    }

    private function parseAmount(mixed $value): ?float
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        $amount = (float) $value;

        return $amount >= 0 ? $amount : null;
    }
}