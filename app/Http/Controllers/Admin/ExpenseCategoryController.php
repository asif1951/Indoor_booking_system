<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExpenseCategory;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ExpenseCategoryController extends Controller
{
    public function index()
    {
        $categories = ExpenseCategory::withCount('expenses')
            ->withSum('expenses', 'amount')
            ->orderBy('name')
            ->get();

        return Inertia::render('Admin/Expenses/Categories', [
            'categories' => $categories,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name'      => 'required|string|max:80|unique:expense_categories,name',
            'icon'      => 'nullable|string|max:20',
            'color'     => 'nullable|string|max:20',
            'is_active' => 'boolean',
        ]);

        $data['is_active'] = $request->boolean('is_active', true);

        ExpenseCategory::create($data);

        return back()->with('success', 'Category created successfully.');
    }

    public function update(Request $request, ExpenseCategory $category)
    {
        $data = $request->validate([
            'name'      => 'required|string|max:80|unique:expense_categories,name,' . $category->id,
            'icon'      => 'nullable|string|max:20',
            'color'     => 'nullable|string|max:20',
            'is_active' => 'boolean',
        ]);

        $category->update($data);

        return back()->with('success', 'Category updated successfully.');
    }

    public function destroy(ExpenseCategory $category)
    {
        if ($category->expenses()->count() > 0) {
            return back()->withErrors([
                'category' => 'Cannot delete — this category has existing expenses.',
            ]);
        }

        $category->delete();

        return back()->with('success', 'Category deleted successfully.');
    }
}