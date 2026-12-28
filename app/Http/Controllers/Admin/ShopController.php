<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Income;
use App\Models\IncomeCategory;
use App\Models\Product;
use App\Models\ShopSale;
use App\Services\ShopStats;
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

    private const TABS = ['sell', 'products', 'purchases', 'sales', 'dues'];
    private const RANGES = ['today', 'week', 'month', 'all', 'custom'];

    /** Protita tab er nijer list: filter + pagination backend e */
    public function index(Request $request)
    {
        $admin = $request->user()->role === 'admin';
        $tab   = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'sell';

        $date = fn (string $k) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query($k)) ? $request->query($k) : '';
        $range = in_array($request->query('range'), self::RANGES, true) ? $request->query('range') : 'today';
        [$from, $to] = $this->rangeDates($range, $date('from'), $date('to'));
        $filters = [
            'range'  => $range,
            'search' => mb_substr(trim((string) $request->query('search', '')), 0, 80),
            'status' => in_array($request->query('status'), ['active', 'inactive', 'low'], true) ? $request->query('status') : '',
            'method' => in_array($request->query('method'), ['cash', 'bkash', 'nagad', 'due'], true) ? $request->query('method') : '',
            'from'   => $from,
            'to'     => $to,
        ];

        [$list, $listTotal] = match ($tab) {
            'sell', 'products' => [$this->productList($tab, $filters, $admin), null],
            'purchases'        => $this->purchaseList($filters),
            'sales'            => $this->saleList($filters),
            'dues'             => $this->dueList($filters['search'], (int) $request->query('page', 1)),
        };
        // tab er badge: koyjon customer er baki ache (period er upor nirbhor kore na)
        $open = $this->openSales()->selectRaw('COUNT(DISTINCT customer_phone) AS c, COALESCE(SUM(total - paid), 0) AS due')->first();

        return Inertia::render('Admin/Shop/Index', [
            'tab'       => $tab,
            'filters'   => $filters,
            'list'      => $list,
            'listTotal' => $listTotal,
            // purchase form er dropdown (kena dam shudhu admin)
            'options'   => Product::orderBy('name')->get(array_merge(['id', 'name', 'stock', 'price', 'is_active'], $admin ? ['cost_price'] : [])),
            'stats'     => in_array($tab, ['sell', 'sales'], true) ? ShopStats::totals($from, $to, $admin) : null,
            'due'       => (float) $open->due,
            'dueCount'  => (int) $open->c,
        ]);
    }

    /** Range -> [from, to] Dhaka date ('' = shima nai). Week dashboard er motoi. */
    private function rangeDates(string $range, string $from, string $to): array
    {
        $now = Carbon::now('Asia/Dhaka');

        return match ($range) {
            'today'  => [$now->toDateString(), $now->toDateString()],
            'week'   => [$now->copy()->startOfWeek()->toDateString(), $now->copy()->endOfWeek()->toDateString()],
            'month'  => [$now->copy()->startOfMonth()->toDateString(), $now->copy()->endOfMonth()->toDateString()],
            'custom' => $from && $to && $from > $to ? [$to, $from] : [$from, $to],
            default  => ['', ''],
        };
    }

    private function productList(string $tab, array $f, bool $admin)
    {
        return Product::query()
            ->when($tab === 'sell', fn ($q) => $q->where('is_active', true))
            ->when($f['search'] !== '', fn ($q) => $q->where('name', 'like', '%' . $f['search'] . '%'))
            ->when($tab === 'products' && $f['status'] === 'active', fn ($q) => $q->where('is_active', true))
            ->when($tab === 'products' && $f['status'] === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($tab === 'products' && $f['status'] === 'low', fn ($q) => $q->whereNotNull('stock')->where('stock', '<=', 5))
            ->orderByDesc('is_active')->orderBy('name')
            ->paginate($tab === 'sell' ? 24 : 20, array_merge(['id', 'name', 'price', 'stock', 'is_active'], $admin ? ['cost_price'] : []))
            ->withQueryString();
    }

    private function purchaseList(array $f): array
    {
        $q = Expense::whereHas('category', fn ($c) => $c->where('name', self::EXPENSE_CATEGORY))
            ->when($f['search'] !== '', fn ($q) => $q->where('title', 'like', '%' . $f['search'] . '%'))
            ->when($f['from'], fn ($q, $v) => $q->whereDate('expense_date', '>=', $v))
            ->when($f['to'], fn ($q, $v) => $q->whereDate('expense_date', '<=', $v));
        $total = (float) (clone $q)->sum('amount');

        return [$q->latest('id')->paginate(20)->withQueryString()->through(fn (Expense $e) => [
            'id'     => $e->id,
            'date'   => $e->expense_date->format('d M Y'),
            'title'  => $e->title,
            'amount' => (float) $e->amount,
        ]), $total];
    }

    private function saleList(array $f): array
    {
        $like = '%' . $f['search'] . '%';
        $q = ShopStats::sales($f['from'], $f['to'])
            ->when($f['search'] !== '', fn ($q) => $q->where(fn ($w) => $w->where('customer_name', 'like', $like)
                ->orWhere('customer_phone', 'like', $like)->orWhere('items', 'like', $like)))
            ->when($f['method'], fn ($q, $v) => $q->where('payment_method', $v));
        $total = (float) (clone $q)->sum('total');

        $page = $q->latest('id')->paginate(20)->withQueryString();
        // ei page er sale gulor shesh edit (ek query)
        $edits = DB::table('shop_sale_edits')->whereIn('shop_sale_id', $page->pluck('id'))->orderBy('id')->get()->keyBy('shop_sale_id');

        return [$page->through(fn (ShopSale $s) => [
            'id'       => $s->id,
            'lines'    => array_map(fn ($i) => ['id' => $i['id'], 'name' => $i['name'], 'price' => (float) $i['price'], 'qty' => (int) $i['qty']], $s->items),
            'paid'     => $s->paid,
            'edited'   => ($e = $edits->get($s->id)) ? [
                'by'     => $e->edited_by,
                'at'     => Carbon::parse($e->created_at)->timezone('Asia/Dhaka')->format('d M, g:i A'),
                'before' => json_decode($e->before, true),
                'note'   => $e->note,
            ] : null,
            'time'     => $s->created_at->timezone('Asia/Dhaka')->format('d M Y, g:i A'),
            'items'    => $this->summary($s->items),
            'total'    => $s->total,
            'discount' => $s->discount,
            'method'   => $s->payment_method,
            'customer' => $s->customer_name,
            'phone'    => $s->customer_phone,
            'due'      => round($s->total - $s->paid, 2),
            'by'       => $s->sold_by,
        ]), $total];
    }

    /** Baki ache emon sale. Baki rakhle mobile lagbei, tai phone index diye khoja jay. */
    private function openSales()
    {
        return ShopSale::whereNotNull('customer_phone')->whereColumn('total', '>', 'paid');
    }

    /** Dues tab: ek mobile number = ek row, beshi baki age. Puro collect hole row chole jay. */
    private function dueList(string $search, int $page): array
    {
        $like = '%' . $search . '%';
        $base = fn () => $this->openSales()->when($search !== '', fn ($q) => $q->whereIn('customer_phone', $this->openSales()
            ->where(fn ($w) => $w->where('customer_name', 'like', $like)->orWhere('customer_phone', 'like', $like))
            ->select('customer_phone')));

        $sum = $base()->selectRaw('COUNT(DISTINCT customer_phone) AS c, COALESCE(SUM(total - paid), 0) AS due')->first();
        // shesh page er shob collect hoye gele ager page dekhay
        $page = max(1, min($page, (int) ceil($sum->c / 20)));

        $list = $base()->selectRaw('customer_phone AS phone, SUM(total - paid) AS due')
            ->groupBy('customer_phone')->orderByDesc('due')->orderBy('phone')
            ->paginate(20, ['*'], 'page', $page, (int) $sum->c)->withQueryString();
        $sales = $this->openSales()->whereIn('customer_phone', $list->pluck('phone'))->orderByDesc('id')->get()->groupBy('customer_phone');

        return [$list->through(function ($r) use ($sales) {
            $mine = $sales[$r->phone];

            return [
                'phone' => (string) $r->phone,
                'name'  => $mine->first()->customer_name,
                'due'   => round((float) $r->due, 2),
                'paid'  => round((float) $mine->sum('paid'), 2),
                'since' => $mine->last()->created_at->timezone('Asia/Dhaka')->format('d M Y'),
                'items' => $this->summary($mine->flatMap(fn ($s) => $s->items)->groupBy('name')
                    ->map(fn ($g, $name) => ['name' => $name, 'qty' => $g->sum('qty')])->values()->all()),
            ];
        }), (float) $sum->due];
    }

    public function sell(Request $request)
    {
        $data = $request->validate([
            'items'          => ['required', 'array', 'min:1', 'max:50'],
            'items.*.id'     => ['required', 'integer', 'distinct'],
            'items.*.qty'    => ['required', 'integer', 'min:1', 'max:1000'],
            'payment_method' => ['required', 'in:cash,bkash,nagad,due'],
            // baki rakhle naam + mobile lagbei
            'customer_name'  => ['required_if:payment_method,due', 'nullable', 'string', 'max:100'],
            'customer_phone' => ['required_if:payment_method,due', 'nullable', 'regex:/^01[3-9]\d{8}$/'],
            'paid'           => ['nullable', 'numeric', 'min:0'],
            'discount'       => ['nullable', 'numeric', 'min:0'],
        ], [
            'customer_name.required_if'  => 'Customer name is required for a due sale.',
            'customer_phone.required_if' => 'Mobile number is required for a due sale.',
            'customer_phone.regex'       => 'Enter a valid 11-digit mobile number (01XXXXXXXXX).',
        ]);

        $total = DB::transaction(function () use ($data, $request) {
            $products = Product::whereIn('id', array_column($data['items'], 'id'))
                ->where('is_active', true)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $items = [];
            $total = 0;
            $cost  = 0;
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
                $items[] = ['id' => $p->id, 'name' => $p->name, 'price' => $p->price, 'cost' => (float) $p->cost_price, 'qty' => (int) $line['qty']];
                $cost += (float) $p->cost_price * $line['qty'];
                $total += $p->price * $line['qty']; // 🔒 dam DB theke
            }

            $discount = round((float) ($data['discount'] ?? 0), 2);
            if ($discount > $total) {
                throw ValidationException::withMessages(['discount' => 'Discount cannot be more than the total.']);
            }
            $total = round($total - $discount, 2);

            $isDue = $data['payment_method'] === 'due';
            $paid  = $isDue ? round((float) ($data['paid'] ?? 0), 2) : $total;
            if ($isDue && $paid >= $total) {
                throw ValidationException::withMessages(['paid' => 'Paid amount must be less than the total for a due sale.']);
            }

            $sale = ShopSale::create([
                'items'          => $items,
                'total'          => $total,
                'discount'       => $discount,
                'cost'           => $cost,
                'paid'           => $paid,
                'payment_method' => $data['payment_method'],
                'customer_name'  => $isDue ? $data['customer_name'] : null,
                'customer_phone' => $isDue ? $data['customer_phone'] : null,
                'sold_by'        => $request->user()->name,
            ]);
            if ($paid > 0) {
                $sale->update(['income_id' => $this->addIncome($sale, $paid, $isDue ? 'part payment' : $data['payment_method'])->id]);
            }

            return $total;
        });

        return back()->with('success', $data['payment_method'] === 'due' ? 'Sold on due.' : 'Sold ৳' . (float) $total . '.');
    }

    /** Baki joma: ek mobile number er purono sale age shodh hoy */
    public function collect(Request $request)
    {
        $data = $request->validate([
            'phone'          => ['required', 'string', 'max:20'],
            'amount'         => ['required', 'numeric', 'min:1'],
            'payment_method' => ['required', 'in:cash,bkash,nagad'],
        ]);

        $taken = DB::transaction(function () use ($data) {
            $left  = round((float) $data['amount'], 2);
            $taken = 0.0;
            $sales = ShopSale::where('customer_phone', $data['phone'])->whereColumn('total', '>', 'paid')
                ->orderBy('id')->lockForUpdate()->get();

            foreach ($sales as $sale) {
                $pay = min($left, round($sale->total - $sale->paid, 2));
                if ($pay <= 0) {
                    break;
                }
                $sale->update(['paid' => round($sale->paid + $pay, 2)]);
                $this->addIncome($sale, $pay, 'due collected, ' . $data['payment_method']);
                $left  = round($left - $pay, 2);
                $taken = round($taken + $pay, 2);
            }

            return $taken;
        });

        if ($taken <= 0) {
            throw ValidationException::withMessages(['amount' => 'No due left for this customer.']);
        }

        return back()->with('success', 'Collected ৳' . $taken . '.');
    }

    /**
     * Admin: bhul sale thik kora. Stock parthokko onujayi bare/kome, income paid er sathe mile,
     * purono line er dam bikrir somoyer tai thake.
     */
    public function updateSale(Request $request, ShopSale $sale)
    {
        $data = $request->validate([
            'items'          => ['required', 'array', 'min:1', 'max:50'],
            'items.*.id'     => ['required', 'integer', 'distinct'],
            'items.*.qty'    => ['required', 'integer', 'min:0', 'max:1000'],
            'discount'       => ['required', 'numeric', 'min:0'],
            'payment_method' => ['required', 'in:cash,bkash,nagad,due'],
            'paid'           => ['nullable', 'numeric', 'min:0'],
            'customer_name'  => ['required_if:payment_method,due', 'nullable', 'string', 'max:100'],
            'customer_phone' => ['required_if:payment_method,due', 'nullable', 'regex:/^01[3-9]\d{8}$/'],
            'note'           => ['nullable', 'string', 'max:200'],
        ], [
            'customer_name.required_if'  => 'Customer name is required for a due sale.',
            'customer_phone.required_if' => 'Mobile number is required for a due sale.',
            'customer_phone.regex'       => 'Enter a valid 11-digit mobile number (01XXXXXXXXX).',
        ]);

        DB::transaction(function () use ($data, $sale, $request) {
            $sale = ShopSale::whereKey($sale->id)->lockForUpdate()->firstOrFail();
            $before = $this->snapshot($sale);
            $old = collect($sale->items)->keyBy('id');
            $new = collect($data['items'])->filter(fn ($l) => $l['qty'] > 0)->keyBy('id');
            if ($new->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'Keep at least one item, or delete the sale.']);
            }

            $ids = $old->keys()->merge($new->keys())->unique();
            $products = Product::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            foreach ($ids as $id) {
                $diff = (int) ($new[$id]['qty'] ?? 0) - (int) ($old[$id]['qty'] ?? 0);
                $p = $products->get($id);
                if ($diff > 0 && (! $p || (! isset($old[$id]) && ! $p->is_active))) {
                    throw ValidationException::withMessages(['items' => 'A product is no longer available.']);
                }
                if ($diff === 0 || ! $p || $p->stock === null) {
                    continue;
                }
                if ($diff > $p->stock) {
                    throw ValidationException::withMessages(['items' => "Only {$p->stock} more {$p->name} in stock."]);
                }
                $p->update(['stock' => $p->stock - $diff]);
            }

            $items = $new->map(function ($line, $id) use ($old, $products) {
                $row = $old[$id] ?? ['id' => (int) $id, 'name' => $products[$id]->name, 'price' => $products[$id]->price, 'cost' => (float) $products[$id]->cost_price];

                return array_merge($row, ['qty' => (int) $line['qty']]);
            })->values()->all();

            $subtotal = array_sum(array_map(fn ($i) => $i['price'] * $i['qty'], $items));
            $discount = round((float) $data['discount'], 2);
            if ($discount > $subtotal) {
                throw ValidationException::withMessages(['discount' => 'Discount cannot be more than the total.']);
            }
            $total = round($subtotal - $discount, 2);
            $isDue = $data['payment_method'] === 'due';
            $paid = $isDue ? round((float) ($data['paid'] ?? 0), 2) : $total;
            if ($paid > $total) {
                throw ValidationException::withMessages(['paid' => 'Paid cannot be more than the total.']);
            }

            $sale->fill([
                'items'          => $items,
                'total'          => $total,
                'discount'       => $discount,
                'cost'           => array_sum(array_map(fn ($i) => ($i['cost'] ?? 0) * $i['qty'], $items)),
                'paid'           => $paid,
                'payment_method' => $data['payment_method'],
                'customer_name'  => $isDue ? $data['customer_name'] : null,
                'customer_phone' => $isDue ? $data['customer_phone'] : null,
            ]);
            $after = $this->snapshot($sale);
            if ($after == $before) {
                throw ValidationException::withMessages(['items' => 'Nothing was changed.']);
            }
            $sale->save();
            $this->syncIncome($sale);

            DB::table('shop_sale_edits')->insert([
                'shop_sale_id' => $sale->id,
                'edited_by'    => $request->user()->name,
                'before'       => json_encode($before),
                'after'        => json_encode($after),
                'note'         => $data['note'] ?? null,
                'created_at'   => now(),
                'updated_at'   => now(),
            ]);
        });

        return back()->with('success', 'Sale updated.');
    }

    private function snapshot(ShopSale $s): array
    {
        return [
            'items'    => $this->summary($s->items),
            'total'    => round((float) $s->total, 2),
            'discount' => round((float) $s->discount, 2),
            'paid'     => round((float) $s->paid, 2),
            'method'   => $s->payment_method,
            'customer' => $s->customer_name,
            'phone'    => $s->customer_phone,
        ];
    }

    /** Ei sale er income gulor jog = paid. Kome gele shesher entry theke kate, barle sale er tarikh e jog hoy. */
    private function syncIncome(ShopSale $sale): void
    {
        $incomes = Income::where('shop_sale_id', $sale->id)->orderByDesc('id')->lockForUpdate()->get();
        $diff = round($sale->paid - (float) $incomes->sum('amount'), 2);

        foreach ($incomes as $income) {
            if ($diff >= 0) {
                break;
            }
            $cut = min((float) $income->amount, -$diff);
            $diff = round($diff + $cut, 2);
            $rest = round((float) $income->amount - $cut, 2);
            $rest > 0 ? $income->update(['amount' => $rest]) : $income->delete();
        }

        if ($diff > 0) {
            $this->addIncome($sale, $diff, 'corrected', $sale->created_at->copy()->timezone('Asia/Dhaka')->toDateString());
        }

        Income::where('shop_sale_id', $sale->id)->update(['title' => mb_strimwidth($this->summary($sale->items), 0, 120, '…')]);
    }

    /** Bhul sale muchle stock ferot ashe ar income o muche jay (admin only) */
    public function destroySale(ShopSale $sale)
    {
        DB::transaction(function () use ($sale) {
            $sale = ShopSale::whereKey($sale->id)->lockForUpdate()->firstOrFail();
            foreach ($sale->items as $line) {
                Product::whereKey($line['id'])->whereNotNull('stock')->increment('stock', $line['qty']);
            }
            Income::where('shop_sale_id', $sale->id)->delete();
            $sale->delete();
        });

        return back()->with('success', 'Sale deleted and stock restored.');
    }

    public function store(Request $request)
    {
        // stock 0 theke shuru, maal ashle Purchase diye barbe
        Product::create(['stock' => 0] + $this->validated($request));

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

    /** Maal kena: product bachai kore quantity + mot dam. Stock barbe, khoroch Expense e jabe */
    public function purchase(Request $request)
    {
        $data = $request->validate([
            'add_expense'  => ['boolean'],
            'items'        => ['required', 'array', 'min:1', 'max:50'],
            'items.*.id'   => ['required', 'integer', 'distinct', 'exists:products,id'],
            'items.*.qty'  => ['required', 'integer', 'min:1', 'max:100000'],
            'items.*.cost' => ['required', 'numeric', 'min:0', 'max:9999999'],
        ], [
            'items.*.id.required'   => 'Please choose a product.',
            'items.*.id.distinct'   => 'The same product is listed twice.',
            'items.*.qty.required'  => 'Please enter the quantity.',
            'items.*.cost.required' => 'Please enter the total cost.',
        ]);

        // tick tule dile shudhu stock barbe (khoroch Expenses page theke nije likhbe)
        $addExpense = $request->boolean('add_expense', true);

        DB::transaction(function () use ($data, $addExpense) {
            foreach (collect($data['items'])->sortBy('id') as $line) {
                $p = Product::whereKey($line['id'])->lockForUpdate()->firstOrFail();
                $cost = (float) $line['cost'];
                $p->update(['stock' => (int) $p->stock + $line['qty']]
                    + ($cost > 0 ? ['cost_price' => round($cost / $line['qty'], 2)] : [])); // shesh kena dam
                if ($addExpense) {
                    $this->stockExpense($p, (int) $line['qty'], $cost);
                }
            }
        });

        return back()->with('success', $addExpense ? 'Purchase saved. Stock and Expenses updated.' : 'Stock updated. Not added to Expenses.');
    }

    /** Hate pawa taka Income e */
    private function addIncome(ShopSale $sale, float $amount, string $how, ?string $date = null): Income
    {
        $category = IncomeCategory::firstOrCreate(
            ['name' => self::INCOME_CATEGORY],
            ['icon' => '🥤', 'color' => '#06b6d4', 'is_active' => true]
        );

        return Income::create([
            'income_category_id' => $category->id,
            'source'             => $category->name,
            'title'              => mb_strimwidth($this->summary($sale->items), 0, 120, '…'),
            'amount'             => $amount,
            'income_date'        => $date ?? Carbon::now('Asia/Dhaka')->toDateString(),
            'note'               => 'Shop sale (' . $how . ')' . ($sale->customer_name ? ' · ' . $sale->customer_name : ''),
            'shop_sale_id'       => $sale->id,
        ]);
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
        if ($request->has('stock')) {
            $data['stock'] = $data['stock'] ?? null; // khali = stock hishab bondho
        } else {
            unset($data['stock']);
        }

        return $data;
    }

    private function summary(array $items): string
    {
        return implode(', ', array_map(fn ($i) => $i['name'] . ' × ' . $i['qty'], $items));
    }
}
