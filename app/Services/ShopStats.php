<?php

namespace App\Services;

use App\Models\Income;
use App\Models\Product;
use App\Models\ShopSale;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Shop er period hisab: Shop page ar Dashboard duitai ekhan theke ney, tai number shob jaygay ek. */
class ShopStats
{
    private const TOP = 5;
    public const LOW_STOCK = 5;

    /** Dhaka date er shuru -> DB (app timezone) */
    public static function dayStart(string $date): string
    {
        return Carbon::parse($date, 'Asia/Dhaka')->startOfDay()->setTimezone(config('app.timezone'))->toDateTimeString();
    }

    /** Period er sale ('' = shima nai) */
    public static function sales(string $from, string $to)
    {
        return ShopSale::query()
            ->when($from, fn ($q, $v) => $q->where('created_at', '>=', self::dayStart($v)))
            ->when($to, fn ($q, $v) => $q->where('created_at', '<', self::dayStart(Carbon::parse($v)->addDay()->toDateString())));
    }

    /** Bikri / profit / due ek query te, hate pawa taka incomes theke. Profit shudhu admin. */
    public static function totals(string $from, string $to, bool $admin): array
    {
        $row = self::sales($from, $to)
            ->selectRaw('COUNT(*) AS c, COALESCE(SUM(total), 0) AS sold, COALESCE(SUM(total - cost), 0) AS profit,
                COALESCE(SUM(discount), 0) AS discount, COALESCE(SUM(total - paid), 0) AS due')
            ->first();
        $received = (float) Income::whereNotNull('shop_sale_id')
            ->when($from, fn ($q, $v) => $q->where('income_date', '>=', $v))
            // date column e time thakleo din ta jeno bad na jay
            ->when($to, fn ($q, $v) => $q->where('income_date', '<', Carbon::parse($v)->addDay()->toDateString()))
            ->sum('amount');

        return [
            'count'    => (int) $row->c,
            'sold'     => (float) $row->sold,
            'received' => $received,
            'discount' => (float) $row->discount,
            'due'      => (float) $row->due,
            'profit'   => $admin ? (float) $row->profit : null,
        ];
    }

    /** Baki ache emon sale. Baki rakhle mobile lagbei, tai phone index diye khoja jay. */
    public static function openSales()
    {
        return ShopSale::whereNotNull('customer_phone')->whereColumn('total', '>', 'paid');
    }

    /** Shop er Dues tab ar Dues page: ek mobile number = ek row, beshi baki age. Puro collect hole row chole jay. */
    public static function dueList(string $search, int $page, string $pageName = 'page'): array
    {
        $like = '%' . $search . '%';
        $base = fn () => self::openSales()->when($search !== '', fn ($q) => $q->whereIn('customer_phone', self::openSales()
            ->where(fn ($w) => $w->where('customer_name', 'like', $like)->orWhere('customer_phone', 'like', $like))
            ->select('customer_phone')));

        $sum = $base()->selectRaw('COUNT(DISTINCT customer_phone) AS c, COALESCE(SUM(total - paid), 0) AS due')->first();
        // shesh page er shob collect hoye gele ager page dekhay
        $page = max(1, min($page, (int) ceil($sum->c / 20)));

        $list = $base()->selectRaw('customer_phone AS phone, SUM(total - paid) AS due')
            ->groupBy('customer_phone')->orderByDesc('due')->orderBy('phone')
            ->paginate(20, ['*'], $pageName, $page, (int) $sum->c)->withQueryString();
        $sales = self::openSales()->whereIn('customer_phone', $list->pluck('phone'))->orderByDesc('id')->get()->groupBy('customer_phone');

        return [$list->through(function ($r) use ($sales) {
            $mine = $sales[$r->phone];

            return [
                'phone' => (string) $r->phone,
                'name'  => $mine->first()->customer_name,
                'due'   => round((float) $r->due, 2),
                'paid'  => round((float) $mine->sum('paid'), 2),
                'since' => $mine->last()->created_at->timezone('Asia/Dhaka')->format('d M Y'),
                'items' => implode(', ', array_map(fn ($i) => $i['name'] . ' × ' . $i['qty'], $mine->flatMap(fn ($s) => $s->items)->groupBy('name')
                    ->map(fn ($g, $name) => ['name' => $name, 'qty' => $g->sum('qty')])->values()->all())),
            ];
        }), (float) $sum->due];
    }

    /** Dashboard er shop section */
    public static function overview(string $from, string $to, bool $admin): array
    {
        $low = Product::where('is_active', true)->whereNotNull('stock')->where('stock', '<=', self::LOW_STOCK);

        return [
            'stats'    => self::totals($from, $to, $admin),
            'products' => self::byProduct($from, $to),
            'payments' => self::byPayment($from, $to),
            'lowCount' => (clone $low)->count(),
            'low'      => $low->orderBy('stock')->orderBy('name')->limit(6)->get(['id', 'name', 'stock']),
            'hasShop'  => Product::exists() || ShopSale::exists(),
        ];
    }

    /** Taka kivabe esheche. Shob gulor jog = period er mot bikri. */
    private static function byPayment(string $from, string $to): array
    {
        $rows = self::sales($from, $to)->toBase()
            ->selectRaw('payment_method AS m, SUM(paid) AS paid, SUM(total - paid) AS due')
            ->groupBy('payment_method')->get()->keyBy('m');
        $paid = fn (string $m) => round((float) ($rows[$m]->paid ?? 0), 2);

        return [
            ['key' => 'cash', 'name' => 'Cash', 'amount' => $paid('cash')],
            ['key' => 'bkash', 'name' => 'bKash', 'amount' => $paid('bkash')],
            ['key' => 'nagad', 'name' => 'Nagad', 'amount' => $paid('nagad')],
            ['key' => 'collected', 'name' => 'Due, collected', 'amount' => $paid('due')],
            ['key' => 'due', 'name' => 'Due, not paid yet', 'amount' => round((float) $rows->sum('due'), 2)],
        ];
    }

    /** Beshi bikri howa product, baki gulo "Other". Discount line onupate bad, tai jog = mot bikri. */
    private static function byProduct(string $from, string $to): array
    {
        // sale add / edit / delete hole key bodlay, tai purono hisab dekhay na
        $v = self::sales($from, $to)->toBase()
            ->selectRaw('COUNT(*) c, SUM(total) t, SUM(discount) d, SUM(cost) k, MAX(id) i, MAX(updated_at) u')->first();
        if (! $v->c) {
            return ['items' => [], 'qty' => 0, 'kinds' => 0];
        }

        return Cache::remember(\App\Support\Tenancy::key('shop.products:' . md5(json_encode([$from, $to, $v]))), 600, function () use ($from, $to) {
            $all = [];
            foreach (self::sales($from, $to)->toBase()->select(['id', 'items', 'total'])->orderBy('id')->cursor() as $sale) {
                $lines = json_decode($sale->items, true) ?: [];
                $gross = array_sum(array_map(fn ($i) => $i['price'] * $i['qty'], $lines));
                $rate  = $gross > 0 ? $sale->total / $gross : 0;
                foreach ($lines as $i) {
                    $all[$i['id']] ??= ['key' => (string) $i['id'], 'name' => $i['name'], 'qty' => 0, 'amount' => 0.0];
                    $all[$i['id']]['name'] = $i['name'];
                    $all[$i['id']]['qty'] += (int) $i['qty'];
                    $all[$i['id']]['amount'] += $i['price'] * $i['qty'] * $rate;
                }
            }
            $all  = collect($all)->sortByDesc('amount')->values();
            $rest = $all->slice(self::TOP);
            $items = $all->take(self::TOP);
            if ($rest->isNotEmpty()) {
                $items->push(['key' => 'other', 'name' => 'Other (' . $rest->count() . ')', 'qty' => $rest->sum('qty'), 'amount' => $rest->sum('amount')]);
            }

            return [
                'items' => $items->map(fn ($p) => ['amount' => round($p['amount'], 2)] + $p)->values()->all(),
                'qty'   => (int) $all->sum('qty'),
                'kinds' => $all->count(),
            ];
        });
    }
}
