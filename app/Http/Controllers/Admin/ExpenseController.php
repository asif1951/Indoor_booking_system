<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Staff;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class ExpenseController extends Controller
{
    public function index(Request $request)
    {
        $search     = trim((string) $request->query('search', ''));
        $categoryId = $request->query('category_id');
        $fromDate   = $request->query('from_date');
        $toDate     = $request->query('to_date');
        $perPage    = (int) $request->query('per_page', 15);
        $perPage    = in_array($perPage, [10, 15, 25, 50, 100], true) ? $perPage : 15;

        // Base query
        $query = Expense::with(['category:id,name,icon,color']);

        // Filters
        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(function ($q) use ($like) {
                $q->where('title', 'like', $like)
                  ->orWhere('note', 'like', $like);
            });
        }

        if ($categoryId) {
            $query->where('expense_category_id', $categoryId);
        }

        if ($fromDate) {
            $query->whereDate('expense_date', '>=', $fromDate);
        }
        if ($toDate) {
            $query->whereDate('expense_date', '<=', $toDate);
        }

        // Pagination
        $expenses = $query
            ->orderByDesc('expense_date')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        // Stats (backend)
        $statsQuery = Expense::query();
        if ($categoryId) $statsQuery->where('expense_category_id', $categoryId);
        if ($fromDate)   $statsQuery->whereDate('expense_date', '>=', $fromDate);
        if ($toDate)     $statsQuery->whereDate('expense_date', '<=', $toDate);

        $stats = [
            'total'      => (clone $statsQuery)->count(),
            'total_amount' => (float) (clone $statsQuery)->sum('amount'),
            'this_month' => (float) Expense::whereMonth('expense_date', now()->month)
                ->whereYear('expense_date', now()->year)
                ->sum('amount'),
            'this_month_count' => Expense::whereMonth('expense_date', now()->month)
                ->whereYear('expense_date', now()->year)
                ->count(),
        ];

        // Categories for filter + form
        $categories = ExpenseCategory::orderBy('name')
            ->get(['id', 'name', 'icon', 'color', 'is_active']);

        // Staff list (for Staff Salary expense)
        $staff = Staff::orderBy('name')
            ->get(['id', 'name', 'designation', 'salary']);

        // Category-wise totals (for charts/stats)
        $categoryStats = Expense::query()
            ->selectRaw('expense_category_id, COUNT(*) as total, SUM(amount) as amount')
            ->when($fromDate, fn ($q) => $q->whereDate('expense_date', '>=', $fromDate))
            ->when($toDate, fn ($q) => $q->whereDate('expense_date', '<=', $toDate))
            ->groupBy('expense_category_id')
            ->with('category:id,name,icon,color')
            ->get();

        return Inertia::render('Admin/Expenses/Index', [
            'expenses'      => $expenses,
            'categories'    => $categories,
            'staff'         => $staff,
            'stats'         => $stats,
            'periods'       => $this->periods($request->query('day')),
            'categoryStats' => $categoryStats,
            'filters'       => [
                'search'      => $search,
                'category_id' => $categoryId,
                'from_date'   => $fromDate,
                'to_date'     => $toDate,
                'per_page'    => $perPage,
            ],
        ]);
    }

    /** Today / This Week / This Month / picked date totals (backend) */
    private function periods(?string $day): array
    {
        $r = \App\Services\PeriodRanges::make($day);
        $t = \App\Services\PeriodRanges::totals(Expense::query(), 'expense_date', 'amount', $r);

        $out = [];
        foreach ($r as $k => [$from, $to]) {
            $out[$k] = ['from' => $from, 'to' => $to] + $t[$k];
        }

        return $out;
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'expense_category_id' => 'required|exists:expense_categories,id',
            'title'               => 'required|string|max:150',
            'amount'              => 'required|numeric|min:0.01',
            'expense_date'        => 'required|date_format:Y-m-d',
            'note'                => 'nullable|string|max:1000',
            'receipt'             => 'nullable|image|max:10240',
        ]);

        if ($request->hasFile('receipt')) {
            $data['receipt_path'] = \App\Services\ImageStore::store($request->file('receipt'), 'expense-receipts', 1280, 250);
        }

        unset($data['receipt']);

        Expense::create($data);

        return back()->with('success', 'Expense added successfully.');
    }

    public function update(Request $request, Expense $expense)
    {
        $data = $request->validate([
            'expense_category_id' => 'required|exists:expense_categories,id',
            'title'               => 'required|string|max:150',
            'amount'              => 'required|numeric|min:0.01',
            'expense_date'        => 'required|date_format:Y-m-d',
            'note'                => 'nullable|string|max:1000',
            'receipt'             => 'nullable|image|max:10240',
        ]);

        $oldReceipt = null;
        if ($request->hasFile('receipt')) {
            // age notun chobi compress kore save, tarpor purono ta muche felo
            $oldReceipt = $expense->receipt_path;
            $data['receipt_path'] = \App\Services\ImageStore::store($request->file('receipt'), 'expense-receipts', 1280, 250);
        }

        unset($data['receipt']);

        $expense->update($data);
        \App\Services\ImageStore::delete($oldReceipt);

        return back()->with('success', 'Expense updated successfully.');
    }

    public function destroy(Expense $expense)
    {
        if ($expense->receipt_path) {
            Storage::disk('public')->delete($expense->receipt_path);
        }

        $expense->delete();

        return back()->with('success', 'Expense deleted successfully.');
    }
}