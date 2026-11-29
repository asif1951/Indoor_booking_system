<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Income;
use App\Models\IncomeCategory;
use Illuminate\Http\Request;

class IncomeCategoryController extends Controller
{
    private function rules(?int $ignoreId = null): array
    {
        return [
            'name'      => ['required', 'string', 'max:60', 'unique:income_categories,name' . ($ignoreId ? ',' . $ignoreId : '')],
            'icon'      => ['nullable', 'string', 'max:8'],
            'color'     => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'is_active' => ['boolean'],
        ];
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules());
        IncomeCategory::create($data);

        return back()->with('success', 'Category created.');
    }

    public function update(Request $request, IncomeCategory $category)
    {
        $data = $request->validate($this->rules($category->id));

        // rename korle ager income gulor source o sync thakbe
        if ($category->name !== $data['name']) {
            Income::where('income_category_id', $category->id)->update(['source' => $data['name']]);
        }
        $category->update($data);

        return back()->with('success', 'Category updated.');
    }

    public function destroy(IncomeCategory $category)
    {
        if ($category->incomes()->exists()) {
            return back()->withErrors(['category' => 'This category already has income entries, so it can\'t be deleted.']);
        }
        $category->delete();

        return back()->with('success', 'Category deleted.');
    }
}