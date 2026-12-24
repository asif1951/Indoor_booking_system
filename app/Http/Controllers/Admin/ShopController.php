<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Income;
use App\Models\IncomeCategory;
use App\Models\Product;
use App\Models\ShopSale;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ShopController extends Controller
{
    private const INCOME_CATEGORY = 'Shop (Water & Drinks)';
    private const EXPENSE_CATEGORY = 'Shop Stock';

    public function index()
    {
        $today = Carbon::now('Asia/Dhaka')->toDateString();
        $month = substr($today, 0, 8) . '01';
        // bikrir taka incomes theke (income_date = Dhaka date)
        $sum = fn (string $from) => (float) Income::whereIn('id', ShopSale::query()->select('income_id'))
            ->whereBetween('income_date', [$from, $today])->sum('amount');

        return Inertia::render('Admin/Shop/Index', [
            // kena dam shudhu admin dekhbe
            'products' => Product::orderByDesc('is_active')->orderBy('name')->get(array_merge(
                ['id', 'name', 'price', 'stock', 'is_active'],
                request()->user()->role === 'admin' ? ['cost_price'] : []
            )),
            'sales'    => ShopSale::latest('id')->paginate(10)->through(fn (ShopSale $s) => [
                'id'     => $s->id,
                'time'   => $s->created_at->timezone('Asia/Dhaka')->format('d M, g:i A'),
                'items'  => $this->summary($s->items),
                'total'  => $s->total,
                'method' => $s->payment_method,
                'by'     => $s->sold_by,
            ]),
            'today' => $sum($today),
            'month' => $sum($month),
        ]);
    }

    public function sell(Request $request)
    {
        $data = $request->validate([
            'items'          => ['required', 'array', 'min:1', 'max:50'],
            'items.*.id'     => ['required', 'integer', 'distinct'],
            'items.*.qty'    => ['required', 'integer', 'min:1', 'max:1000'],
            'payment_method' => ['required', 'in:cash,bkash,nagad'],
        ]);

        $total = DB::transaction(function () use ($data, $request) {
            $products = Product::whereIn('id', array_column($data['items'], 'id'))
                ->where('is_active', true)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $items = [];
            $total = 0;
            foreach ($data['items'] as $line) {
                $p = $products->get($line['id']);
                if (! $p) {
                    throw ValidationException::withMessages(['items' => 'A product is no longer available.']);
                }
                if ($p->stock !== null) {
                    if ($p->stock < $line['qty']) {
                        throw ValidationException::withMessages(['items' => "Only {$p->stock} {$p->name} left in stock."]);
                    }
                    $p->decrement('stock', $line['qty']);
                }
                $items[] = ['id' => $p->id, 'name' => $p->name, 'price' => $p->price, 'qty' => (int) $line['qty']];
                $total += $p->price * $line['qty']; // 🔒 dam DB theke
            }

            $category = IncomeCategory::firstOrCreate(
                ['name' => self::INCOME_CATEGORY],
                ['icon' => '🥤', 'color' => '#06b6d4', 'is_active' => true]
            );
            $income = Income::create([
                'income_category_id' => $category->id,
                'source'             => $category->name,
                'title'              => mb_strimwidth($this->summary($items), 0, 120, '…'),
                'amount'             => $total,
                'income_date'        => Carbon::now('Asia/Dhaka')->toDateString(),
                'note'               => 'Shop sale (' . $data['payment_method'] . ')',
            ]);
            ShopSale::create([
                'items'          => $items,
                'total'          => $total,
                'payment_method' => $data['payment_method'],
                'income_id'      => $income->id,
                'sold_by'        => $request->user()->name,
            ]);

            return $total;
        });

        return back()->with('success', 'Sold ৳' . (float) $total . '.');
    }

    /** Bhul sale muchle stock ferot ashe ar income o muche jay (admin only) */
    public function destroySale(ShopSale $sale)
    {
        DB::transaction(function () use ($sale) {
            $sale = ShopSale::whereKey($sale->id)->lockForUpdate()->firstOrFail();
            foreach ($sale->items as $line) {
                Product::whereKey($line['id'])->whereNotNull('stock')->increment('stock', $line['qty']);
            }
            Income::whereKey($sale->income_id)->delete();
            $sale->delete();
        });

        return back()->with('success', 'Sale deleted and stock restored.');
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $request->validate(['add_expense' => ['boolean']]);

        DB::transaction(function () use ($data, $request) {
            $p = Product::create($data);
            // shurur stock er kena dam Expense e (tick thakle)
            if ($request->boolean('add_expense') && $p->stock > 0) {
                $this->stockExpense($p, $p->stock, round($p->stock * $p->cost_price, 2));
            }
        });

        return back()->with('success', 'Product added.');
    }

    public function update(Request $request, Product $product)
    {
        $product->update($this->validated($request, $product));

        return back()->with('success', 'Product updated.');
    }

    public function destroy(Product $product)
    {
        $product->delete(); // purono sale e naam/dam thake

        return back()->with('success', 'Product deleted.');
    }

    /** Notun maal ashle: stock jog, ar kena dam dile Expense e jay */
    public function restock(Request $request, Product $product)
    {
        $data = $request->validate([
            'qty'  => ['required', 'integer', 'min:1', 'max:100000'],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
        ]);

        DB::transaction(function () use ($data, $product) {
            $p = Product::whereKey($product->id)->lockForUpdate()->firstOrFail();
            $cost = (float) ($data['cost'] ?? 0);
            $p->update(['stock' => (int) $p->stock + $data['qty']]
                + ($cost > 0 ? ['cost_price' => round($cost / $data['qty'], 2)] : [])); // shesh kena dam

            if ($cost > 0) {
                $this->stockExpense($p, $data['qty'], $cost);
            }
        });

        return back()->with('success', 'Stock added.');
    }

    private function stockExpense(Product $p, int $qty, float $amount): void
    {
        if ($amount <= 0) {
            return;
        }
        $category = ExpenseCategory::firstOrCreate(
            ['name' => self::EXPENSE_CATEGORY],
            ['icon' => '🥤', 'color' => '#06b6d4', 'is_active' => true]
        );
        Expense::create([
            'expense_category_id' => $category->id,
            'title'               => $p->name . ' × ' . $qty,
            'amount'              => $amount,
            'expense_date'        => Carbon::now('Asia/Dhaka')->toDateString(),
        ]);
    }

    private function validated(Request $request, ?Product $product = null): array
    {
        $data = $request->validate([
            'name'      => ['required', 'string', 'max:80', Rule::unique('products', 'name')->ignore($product?->id)],
            'cost_price' => ['required', 'numeric', 'min:0', 'max:999999'],
            'price'     => ['required', 'numeric', 'min:1', 'max:999999'],
            'stock'     => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'is_active' => ['required', 'boolean'],
        ]);
        $data['stock'] = $data['stock'] ?? null;

        return $data;
    }

    private function summary(array $items): string
    {
        return implode(', ', array_map(fn ($i) => $i['name'] . ' × ' . $i['qty'], $items));
    }
}
