<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Income;
use App\Models\IncomeCategory;
use Illuminate\Http\Request;
use Inertia\Inertia;

class IncomeController extends Controller
{
    public function index(Request $request)
    {
        $today = now()->toDateString();
        $from  = $request->input('from') ?: now()->startOfMonth()->toDateString();
        $to    = $request->input('to') ?: now()->endOfMonth()->toDateString();

        $search     = trim((string) $request->input('search', ''));
        $categoryId = $request->input('category_id');
        $perPage    = in_array((int) $request->input('per_page'), [10, 15, 25, 50, 100], true)
            ? (int) $request->input('per_page') : 15;

        return Inertia::render('Admin/Income/Index', [
            'today'   => $today,
            'filters' => [
                'from' => $from, 'to' => $to, 'search' => $search,
                'category_id' => $categoryId, 'per_page' => $perPage,
            ],

            'categories' => fn () => IncomeCategory::withCount('incomes')
                ->orderBy('name')->get(['id', 'name', 'icon', 'color', 'is_active']),

            'incomes' => fn () => Income::query()
                ->select(['id', 'income_category_id', 'source', 'title', 'amount', 'income_date', 'note'])
                ->with('category:id,name,icon,color')
                ->whereBetween('income_date', [$from, $to])
                ->when($categoryId, fn ($q, $id) => $q->where('income_category_id', $id))
                ->when($search !== '', fn ($q) => $q->where(function ($w) use ($search) {
                    $w->where('title', 'like', "%{$search}%")->orWhere('note', 'like', "%{$search}%");
                }))
                ->orderByDesc('income_date')->orderByDesc('id')
                ->paginate($perPage)->withQueryString(),

            'periods'   => fn () => $this->periods($request->input('day')),
            'summary'   => fn () => $this->summary($from, $to),
            'breakdown' => fn () => $this->breakdown($from, $to),
            'payments'  => fn () => $this->bookingStats($from, $to)['payments'],
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        Income::create($data);

        return back()->with('success', 'Income added.');
    }

    public function update(Request $request, Income $income)
    {
        $this->assertNotShopSale($income);
        $income->update($this->validated($request));

        return back()->with('success', 'Income updated.');
    }

    public function destroy(Income $income)
    {
        $this->assertNotShopSale($income);
        $income->delete();

        return back()->with('success', 'Income deleted.');
    }

    /* ---------------- helpers ---------------- */

    private function assertNotShopSale(Income $income): void
    {
        if (\App\Models\ShopSale::where('income_id', $income->id)->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'amount' => 'This entry is a shop sale. Delete it from the Shop page instead.',
            ]);
        }
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'income_category_id' => ['required', 'exists:income_categories,id'],
            'title'              => ['nullable', 'string', 'max:120'],
            'amount'             => ['required', 'numeric', 'min:0.01'],
            'income_date'        => ['required', 'date'],
            'note'               => ['nullable', 'string', 'max:1000'],
        ]);

        $data['source'] = IncomeCategory::whereKey($data['income_category_id'])->value('name');

        return $data;
    }

    /** Today / This Week / This Month / picked date: booking (confirmed) + other income */
    private function periods(?string $day): array
    {
        $r = \App\Services\PeriodRanges::make($day);
        $b = \App\Services\PeriodRanges::totals(Booking::where('status', 'confirmed'), 'booking_date', 'paid_amount', $r);
        $o = \App\Services\PeriodRanges::totals(Income::query(), 'income_date', 'amount', $r);

        $out = [];
        foreach ($r as $k => [$from, $to]) {
            $out[$k] = [
                'from' => $from, 'to' => $to,
                'total' => $b[$k]['total'] + $o[$k]['total'],
                'count' => $b[$k]['count'] + $o[$k]['count'],
            ];
        }

        return $out;
    }

    private function summary(string $from, string $to): array
    {
        $other   = Income::whereBetween('income_date', [$from, $to])
            ->selectRaw('COUNT(*) as c, COALESCE(SUM(amount),0) as t')->first();
        $booking = $this->bookingStats($from, $to);

        return [
            'total'         => (float) $booking['total'] + (float) $other->t,
            'booking_total' => (float) $booking['total'],
            'booking_count' => (int) $booking['count'],
            'other_total'   => (float) $other->t,
            'other_count'   => (int) $other->c,
        ];
    }

    private function breakdown(string $from, string $to): array
    {
        $cats = IncomeCategory::get(['id', 'name', 'icon', 'color'])->keyBy('id');

        $rows = Income::whereBetween('income_date', [$from, $to])
            ->selectRaw('income_category_id, source, COUNT(*) as c, SUM(amount) as t')
            ->groupBy('income_category_id', 'source')
            ->orderByDesc('t')->get()
            ->map(function ($r) use ($cats) {
                $c = $cats->get($r->income_category_id);

                return [
                    'key'   => 'c' . ($r->income_category_id ?? $r->source),
                    'type'  => 'category',
                    'label' => $c->name ?? ($r->source ?: 'Other'),
                    'icon'  => $c->icon ?? '💰',
                    'color' => $c->color ?? '#10b981',
                    'total' => (float) $r->t,
                    'count' => (int) $r->c,
                ];
            })->all();

        $b = $this->bookingStats($from, $to);
        if ($b['count'] > 0) {
            array_unshift($rows, [
                'key' => 'booking', 'type' => 'booking', 'label' => 'Bookings',
                'icon' => '🏟️', 'color' => '#3b82f6',
                'total' => (float) $b['total'], 'count' => (int) $b['count'],
            ]);
        }

        usort($rows, fn ($a, $z) => $z['total'] <=> $a['total']);

        return $rows;
    }

    /**
     * ✅ Booking income stats — bookings.price ব্যবহার করে
     * (bookings টেবিলে amount কলাম নেই, price আছে)
     */
    private function bookingStats(string $from, string $to): array
    {
        static $cache = [];
        $k = $from . $to;
        if (isset($cache[$k])) {
            return $cache[$k];
        }

        $payments = Booking::where('status', 'confirmed')
            ->whereBetween('booking_date', [$from, $to])
            ->selectRaw('payment_method as label, COUNT(*) as count, COALESCE(SUM(paid_amount),0) as total')
            ->groupBy('payment_method')->orderByDesc('total')->get()
            ->map(fn ($p) => [
                'label' => ucfirst((string) ($p->label ?: 'Cash')),
                'count' => (int) $p->count,
                'total' => (float) $p->total,
            ])->all();

        return $cache[$k] = [
            'total'    => array_sum(array_column($payments, 'total')),
            'count'    => array_sum(array_column($payments, 'count')),
            'payments' => $payments,
        ];
    }
}