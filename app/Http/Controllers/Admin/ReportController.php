<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Ground;
use App\Models\Income;
use App\Models\ShopSale;
use App\Models\IncomeCategory;
use App\Models\ManageSports;
use App\Models\Setting;
use App\Models\Staff;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * Admin reports. Print page = halka server-rendered Blade (Vue lage na => fast).
 * Pagination, filter, total — shob backend (database) e hoy; browser e kono hisab hoy na.
 */
class ReportController extends Controller
{
    private const TYPES = [
        'bookings' => 'Booking Report',
        'income'   => 'Income Report',
        'expenses' => 'Expense Report',
        'daily'    => 'Daily Statement',
        'monthly'  => 'Profit & Loss (Monthly)',
        'grounds'  => 'Ground & Sport Report',
        'staff'    => 'Staff Report',
        'shop'     => 'Shop Sales Report',
        'customers' => 'Customer Report',
        'dues'     => 'Due Report',
        'discounts' => 'Discount & Offer Report',
    ];

    private const PER_PAGE = [25, 50, 100];

    /** Reports hub (Inertia) — report choose + filter, tarpor print page new tab e khole */
    /** Manager shudhu ei report gulo dekhte pare. */
    private const MANAGER_TYPES = ['bookings', 'daily', 'grounds', 'shop', 'dues'];

    private function allowedType(?string $type): bool
    {
        if (! \App\Support\Features::reportAllowed((string) $type)) {
            return false;
        }
        $role = auth()->user()?->role;

        return $role === 'admin' || ($role === 'manager' && in_array($type, self::MANAGER_TYPES, true));
    }

    public function index()
    {
        abort_if(request('type') && ! $this->allowedType((string) request('type')), 403);

        return Inertia::render('Admin/Reports/Index', [
            'today'      => now()->toDateString(),
            'type'       => in_array(request('type'), array_keys(self::TYPES), true) ? request('type') : '',
            'grounds'    => Ground::orderBy('name')->get(['id', 'name']),
            'sports'     => ManageSports::orderBy('name')->get(['id', 'name', 'ground_id']),
            'incomeCats' => IncomeCategory::orderBy('name')->get(['id', 'name']),
            'expenseCats' => ExpenseCategory::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(Request $request, string $type)
    {
        abort_unless(isset(self::TYPES[$type]), 404);
        abort_unless($this->allowedType($type), 403);

        $from = $this->date($request->query('from'), now()->startOfMonth());
        $to   = $this->date($request->query('to'), now()->endOfMonth());
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        $perPage = in_array((int) $request->query('per_page'), self::PER_PAGE, true)
            ? (int) $request->query('per_page') : 50;

        $r = match ($type) {
            'bookings' => $this->bookings($request, $from, $to, $perPage),
            'income'   => $this->income($request, $from, $to, $perPage),
            'expenses' => $this->expenses($request, $from, $to, $perPage),
            'daily'    => $this->statement($from, $to, $perPage, false),
            'monthly'  => $this->statement($from, $to, $perPage, true),
            'grounds'  => $this->grounds($from, $to, $perPage),
            'staff'    => $this->staff($request, $perPage),
            'shop'     => $this->shop($request, $from, $to, $perPage),
            'customers' => $this->customers($from, $to, $perPage),
            'dues'     => $this->bookingMoney($request, $from, $to, $perPage, 'due_amount'),
            'discounts' => $this->bookingMoney($request, $from, $to, $perPage, 'discount_amount'),
        };

        $r['title']  = self::TYPES[$type];
        $r['type']   = $type;
        $r['period'] = $type === 'staff'
            ? 'As of ' . now('Asia/Dhaka')->format('d M Y')
            : Carbon::parse($from)->format('d M Y') . ' – ' . Carbon::parse($to)->format('d M Y');
        $r['perPage'] = $perPage;
        $r['perPageOptions'] = self::PER_PAGE;

        return response()
            ->view('reports.print', [
                'r'      => $r,
                'site'   => Setting::footerData(),
                'issued' => now('Asia/Dhaka')->format('d M Y, g:i A'),
            ])
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store, private');
    }

    /* ======================= reports ======================= */

    private function bookings(Request $request, string $from, string $to, int $perPage): array
    {
        $status = in_array($request->query('status'), ['pending', 'confirmed', 'cancelled'], true) ? $request->query('status') : null;
        $ground = (int) $request->query('ground_id') ?: null;
        $sport  = (int) $request->query('sport_id') ?: null;
        $pay    = trim((string) $request->query('payment_method', '')) ?: null;

        $base = fn () => Booking::query()
            ->whereBetween('booking_date', [$from, $to])
            ->when($status, fn ($q, $v) => $q->where('status', $v))
            ->when($ground, fn ($q, $v) => $q->where('ground_id', $v))
            ->when($sport, fn ($q, $v) => $q->where('sport_id', $v))
            ->when($pay, fn ($q, $v) => $q->where('payment_method', $v));

        // grand summary — ekta grouped query
        $sum = $base()->selectRaw('status, COUNT(*) c, COALESCE(SUM(price),0) t, COALESCE(SUM(paid_amount),0) p, COALESCE(SUM(due_amount),0) d, COALESCE(SUM(discount_amount),0) x')->groupBy('status')->get()->keyBy('status');
        $get = fn ($s, $f) => (float) ($sum[$s]->$f ?? 0);

        $page = $base()
            ->with(['slot:id,start_time,end_time', 'ground:id,name', 'sport:id,name'])
            ->select(['id', 'booking_code', 'booking_date', 'customer_name', 'customer_phone', 'recurring_slot_id', 'ground_id', 'sport_id', 'price', 'discount_amount', 'paid_amount', 'due_amount', 'status', 'payment_method'])
            ->orderBy('booking_date')->orderBy('id')
            ->paginate($perPage)->withQueryString();

        $n = ($page->currentPage() - 1) * $perPage;
        $rows = $page->getCollection()->values()->map(fn ($b, $k) => [
            $n + $k + 1,
            $b->booking_date->format('d M Y'),
            $b->booking_code,
            $b->customer_name,
            $b->customer_phone,
            trim(($b->ground->name ?? '') . ($b->sport ? ' / ' . $b->sport->name : '')) ?: '—',
            $b->slot ? $this->t($b->slot->start_time) . ' – ' . $this->t($b->slot->end_time) : '—',
            ucfirst((string) ($b->payment_method ?: 'cash')),
            ucfirst($b->status),
            $this->money($b->price) . ($b->discount_amount > 0 ? ' (disc. ' . $this->money($b->discount_amount) . ')' : ''),
            $this->money($b->paid_amount),
            $this->money($b->due_amount),
        ])->all();

        $filters = array_filter([
            'Status' => $status ? ucfirst($status) : null,
            'Ground' => $ground ? Ground::whereKey($ground)->value('name') : null,
            'Sport'  => $sport ? ManageSports::whereKey($sport)->value('name') : null,
            'Payment' => $pay ? ucfirst($pay) : null,
        ]);

        return [
            'landscape' => false,
            'filters'   => $filters,
            'cards'     => [
                ['Total bookings', (int) $sum->sum('c')],
                ['Confirmed', (int) $get('confirmed', 'c') . ' · ' . $this->money($get('confirmed', 'p')) . ' collected'],
                ['Pending', (int) $get('pending', 'c') . ' · ' . $this->money($get('pending', 't'))],
                ['Cancelled', (int) $get('cancelled', 'c')],
            ],
            'cols'      => [['#', 'n'], ['Date'], ['Code'], ['Customer'], ['Phone'], ['Ground / Sport'], ['Time'], ['Payment'], ['Status'], ['Price', 'r'], ['Paid', 'r'], ['Due', 'r']],
            'rows'      => $rows,
            'foot'      => [
                ['Confirmed income collected (all pages)', $this->money($get('confirmed', 'p'))],
                ['Total due (confirmed bookings)', $this->money($get('confirmed', 'd'))],
                ['Total discount given (confirmed bookings)', $this->money($get('confirmed', 'x'))],
            ],
            'paginator' => $page,
        ];
    }

    private function income(Request $request, string $from, string $to, int $perPage): array
    {
        $cat = (int) $request->query('category_id') ?: null;

        $incomeQ = fn () => Income::query()->whereBetween('income_date', [$from, $to])
            ->when($cat, fn ($q, $v) => $q->where('income_category_id', $v));

        $page = $incomeQ()
            ->with('category:id,name')
            ->select(['id', 'income_category_id', 'source', 'title', 'amount', 'income_date', 'note'])
            ->orderBy('income_date')->orderBy('id')
            ->paginate($perPage)->withQueryString();

        $other   = (float) $incomeQ()->sum('amount');
        $otherN  = (int) $incomeQ()->count();

        $blocks = [];
        $booking = ['count' => 0, 'total' => 0.0];
        if (! $cat) {
            $pay = Booking::where('status', 'confirmed')->whereBetween('booking_date', [$from, $to])
                ->selectRaw('payment_method, COUNT(*) c, COALESCE(SUM(paid_amount),0) t')
                ->groupBy('payment_method')->orderByDesc('t')->get();
            $booking = ['count' => (int) $pay->sum('c'), 'total' => (float) $pay->sum('t')];
            if ($pay->isNotEmpty()) {
                $blocks[] = [
                    'title' => 'Booking income by payment method (confirmed)',
                    'cols'  => [['Payment'], ['Bookings', 'r'], ['Amount', 'r']],
                    'rows'  => $pay->map(fn ($p) => [ucfirst((string) ($p->payment_method ?: 'cash')), (int) $p->c, $this->money($p->t)])->all(),
                    'foot'  => ['Total', $booking['count'], $this->money($booking['total'])],
                ];
            }
        }

        $byCat = $incomeQ()->selectRaw('income_category_id, source, COUNT(*) c, SUM(amount) t')
            ->groupBy('income_category_id', 'source')->orderByDesc('t')->get();
        if ($byCat->isNotEmpty()) {
            $names = IncomeCategory::pluck('name', 'id');
            $blocks[] = [
                'title' => 'Other income by category',
                'cols'  => [['Category'], ['Entries', 'r'], ['Amount', 'r']],
                'rows'  => $byCat->map(fn ($c) => [$names[$c->income_category_id] ?? ($c->source ?: 'Other'), (int) $c->c, $this->money($c->t)])->all(),
                'foot'  => ['Total', $otherN, $this->money($other)],
            ];
        }

        $n = ($page->currentPage() - 1) * $perPage;
        $rows = $page->getCollection()->values()->map(fn ($i, $k) => [
            $n + $k + 1,
            $i->income_date->format('d M Y'),
            $i->category->name ?? ($i->source ?: '—'),
            $i->title ?: '—',
            $i->note ?: '—',
            $this->money($i->amount),
        ])->all();

        return [
            'landscape' => false,
            'filters'   => array_filter(['Category' => $cat ? IncomeCategory::whereKey($cat)->value('name') : null]),
            'cards'     => [
                ['Booking income', $this->money($booking['total'])],
                ['Other income', $this->money($other)],
                ['Total income', $this->money($booking['total'] + $other)],
            ],
            'blocks'    => $blocks,
            'tableTitle' => 'Other income entries',
            'cols'      => [['#', 'n'], ['Date'], ['Category'], ['Title'], ['Note'], ['Amount', 'r']],
            'rows'      => $rows,
            'foot'      => [['Other income total (all pages)', $this->money($other)]],
            'paginator' => $page,
        ];
    }

    private function expenses(Request $request, string $from, string $to, int $perPage): array
    {
        $cat = (int) $request->query('category_id') ?: null;

        $q = fn () => Expense::query()->whereBetween('expense_date', [$from, $to])
            ->when($cat, fn ($x, $v) => $x->where('expense_category_id', $v));

        $page = $q()->with('category:id,name')
            ->select(['id', 'expense_category_id', 'title', 'amount', 'expense_date', 'note'])
            ->orderBy('expense_date')->orderBy('id')
            ->paginate($perPage)->withQueryString();

        $total = (float) $q()->sum('amount');
        $count = (int) $q()->count();

        $byCat = $q()->selectRaw('expense_category_id, COUNT(*) c, SUM(amount) t')
            ->groupBy('expense_category_id')->orderByDesc('t')->get();
        $names = ExpenseCategory::pluck('name', 'id');
        $blocks = $byCat->isEmpty() ? [] : [[
            'title' => 'Expense by category',
            'cols'  => [['Category'], ['Entries', 'r'], ['Amount', 'r']],
            'rows'  => $byCat->map(fn ($c) => [$names[$c->expense_category_id] ?? 'Uncategorised', (int) $c->c, $this->money($c->t)])->all(),
            'foot'  => ['Total', $count, $this->money($total)],
        ]];

        $n = ($page->currentPage() - 1) * $perPage;
        $rows = $page->getCollection()->values()->map(fn ($e, $k) => [
            $n + $k + 1,
            $e->expense_date->format('d M Y'),
            $e->category->name ?? '—',
            $e->title ?: '—',
            $e->note ?: '—',
            $this->money($e->amount),
        ])->all();

        return [
            'landscape' => false,
            'filters'   => array_filter(['Category' => $cat ? ExpenseCategory::whereKey($cat)->value('name') : null]),
            'cards'     => [['Entries', $count], ['Total expense', $this->money($total)]],
            'blocks'    => $blocks,
            'tableTitle' => 'Expense entries',
            'cols'      => [['#', 'n'], ['Date'], ['Category'], ['Title'], ['Note'], ['Amount', 'r']],
            'rows'      => $rows,
            'foot'      => [['Expense total (all pages)', $this->money($total)]],
            'paginator' => $page,
        ];
    }

    /** Daily / Monthly: booking income + other income - expense. Ekta UNION query, DB te paginate. */
    private function statement(string $from, string $to, int $perPage, bool $monthly): array
    {
        $key = fn ($col) => $monthly ? "DATE_FORMAT($col,'%Y-%m')" : "DATE($col)";

        $b = \App\Support\Tenancy::table('bookings')->where('status', 'confirmed')->whereBetween('booking_date', [$from, $to])
            ->selectRaw($key('booking_date') . ' AS k, COUNT(*) AS bc, SUM(paid_amount) AS bi, 0 AS oi, 0 AS ex')
            ->groupBy('k');
        $i = \App\Support\Tenancy::table('incomes')->whereBetween('income_date', [$from, $to])
            ->selectRaw($key('income_date') . ' AS k, 0, 0, SUM(amount), 0')->groupBy('k');
        $e = \App\Support\Tenancy::table('expenses')->whereBetween('expense_date', [$from, $to])
            ->selectRaw($key('expense_date') . ' AS k, 0, 0, 0, SUM(amount)')->groupBy('k');

        $page = DB::query()->fromSub($b->unionAll($i)->unionAll($e), 'u')
            ->selectRaw('k, SUM(bc) bc, SUM(bi) bi, SUM(oi) oi, SUM(ex) ex')
            ->groupBy('k')->orderBy('k')
            ->paginate($perPage)->withQueryString();

        $rows = [];
        $pg = ['bi' => 0, 'oi' => 0, 'ex' => 0];
        foreach ($page->items() as $x) {
            $inc = $x->bi + $x->oi;
            $pg['bi'] += $x->bi; $pg['oi'] += $x->oi; $pg['ex'] += $x->ex;
            $rows[] = [
                $monthly ? Carbon::createFromFormat('Y-m', $x->k)->format('F Y') : Carbon::parse($x->k)->format('D, d M Y'),
                (int) $x->bc,
                $this->money($x->bi),
                $this->money($x->oi),
                $this->money($inc),
                $this->money($x->ex),
                $this->money($inc - $x->ex, true),
            ];
        }

        // grand totals (puro range)
        $bt = Booking::where('status', 'confirmed')->whereBetween('booking_date', [$from, $to])
            ->selectRaw('COUNT(*) c, COALESCE(SUM(paid_amount),0) t')->first();
        $ot = (float) Income::whereBetween('income_date', [$from, $to])->sum('amount');
        $et = (float) Expense::whereBetween('expense_date', [$from, $to])->sum('amount');
        $inc = (float) $bt->t + $ot;

        return [
            'landscape' => false,
            'filters'   => [],
            'cards'     => [
                ['Booking income', $this->money($bt->t)],
                ['Other income', $this->money($ot)],
                ['Total income', $this->money($inc)],
                ['Total expense', $this->money($et)],
                [$inc - $et >= 0 ? 'Net profit' : 'Net loss', $this->money($inc - $et, true)],
            ],
            'cols'      => [[$monthly ? 'Month' : 'Date'], ['Bookings', 'r'], ['Booking income', 'r'], ['Other income', 'r'], ['Total income', 'r'], ['Expense', 'r'], ['Net', 'r']],
            'rows'      => $rows,
            'pageFoot'  => ['This page', '', $this->money($pg['bi']), $this->money($pg['oi']), $this->money($pg['bi'] + $pg['oi']), $this->money($pg['ex']), $this->money($pg['bi'] + $pg['oi'] - $pg['ex'], true)],
            'foot'      => [
                ['Total income', $this->money($inc)],
                ['Total expense', $this->money($et)],
                ['Net ' . ($inc - $et >= 0 ? 'profit' : 'loss'), $this->money($inc - $et, true)],
            ],
            'paginator' => $page,
        ];
    }

    private function grounds(string $from, string $to, int $perPage): array
    {
        $page = Booking::query()
            ->leftJoin('grounds', 'grounds.id', '=', 'bookings.ground_id')
            ->leftJoin('manage_sports', 'manage_sports.id', '=', 'bookings.sport_id')
            ->whereBetween('bookings.booking_date', [$from, $to])
            ->selectRaw("grounds.name AS g, manage_sports.name AS s, COUNT(*) total,
                SUM(bookings.status='confirmed') ok, SUM(bookings.status='pending') pe, SUM(bookings.status='cancelled') ca,
                COALESCE(SUM(CASE WHEN bookings.status='confirmed' THEN bookings.paid_amount END),0) rev")
            ->groupBy('bookings.ground_id', 'bookings.sport_id', 'grounds.name', 'manage_sports.name')
            ->orderBy('grounds.name')->orderBy('manage_sports.name')
            ->paginate($perPage)->withQueryString();

        $t = Booking::whereBetween('booking_date', [$from, $to])
            ->selectRaw("COUNT(*) total, SUM(status='confirmed') ok, SUM(status='pending') pe, SUM(status='cancelled') ca,
                COALESCE(SUM(CASE WHEN status='confirmed' THEN paid_amount END),0) rev")->first();

        $rows = collect($page->items())->map(fn ($x) => [
            $x->g ?: '—', $x->s ?: '—', (int) $x->total, (int) $x->ok, (int) $x->pe, (int) $x->ca, $this->money($x->rev),
        ])->all();

        return [
            'landscape' => false,
            'filters'   => [],
            'cards'     => [
                ['Total bookings', (int) $t->total],
                ['Confirmed', (int) $t->ok],
                ['Pending', (int) $t->pe],
                ['Cancelled', (int) $t->ca],
                ['Confirmed revenue', $this->money($t->rev)],
            ],
            'cols'      => [['Ground'], ['Sport'], ['Total', 'r'], ['Confirmed', 'r'], ['Pending', 'r'], ['Cancelled', 'r'], ['Revenue', 'r']],
            'rows'      => $rows,
            'foot'      => [['Confirmed revenue (all pages)', $this->money($t->rev)]],
            'paginator' => $page,
        ];
    }

    private function staff(Request $request, int $perPage): array
    {
        $status = in_array($request->query('status'), ['active', 'inactive'], true) ? $request->query('status') : null;

        $q = fn () => Staff::query()->when($status, fn ($x, $v) => $x->where('is_active', $v === 'active'));

        $page = $q()->select(['id', 'name', 'designation', 'phone', 'salary', 'joining_date', 'is_active'])
            ->orderBy('name')->paginate($perPage)->withQueryString();

        $agg = $q()->selectRaw('COUNT(*) c, SUM(is_active) a, COALESCE(SUM(salary),0) all_s, COALESCE(SUM(CASE WHEN is_active THEN salary END),0) act_s')->first();

        $n = ($page->currentPage() - 1) * $perPage;
        $rows = $page->getCollection()->values()->map(fn ($s, $k) => [
            $n + $k + 1, $s->name, $s->designation ?: '—', $s->phone ?: '—',
            $s->joining_date ? Carbon::parse($s->joining_date)->format('d M Y') : '—',
            $s->is_active ? 'Active' : 'Inactive',
            $this->money($s->salary),
        ])->all();

        return [
            'landscape' => false,
            'filters'   => array_filter(['Status' => $status ? ucfirst($status) : null]),
            'cards'     => [
                ['Total staff', (int) $agg->c],
                ['Active', (int) $agg->a],
                ['Monthly salary (active)', $this->money($agg->act_s)],
            ],
            'cols'      => [['#', 'n'], ['Name'], ['Designation'], ['Phone'], ['Joined'], ['Status'], ['Salary', 'r']],
            'rows'      => $rows,
            'foot'      => [['Monthly salary — active staff', $this->money($agg->act_s)]],
            'paginator' => $page,
        ];
    }

    private function shop(Request $request, string $from, string $to, int $perPage): array
    {
        $pay = in_array($request->query('payment_method'), ['cash', 'bkash', 'nagad', 'due'], true) ? $request->query('payment_method') : null;
        // from/to Dhaka date, created_at app timezone e
        $tz    = config('app.timezone');
        $start = Carbon::parse($from, 'Asia/Dhaka')->startOfDay()->setTimezone($tz);
        $end   = Carbon::parse($to, 'Asia/Dhaka')->endOfDay()->setTimezone($tz);

        $base = fn () => ShopSale::query()->whereBetween('created_at', [$start, $end])
            ->when($pay, fn ($q, $v) => $q->where('payment_method', $v));

        // product onujayi mot (shudhu items column, chunk kore)
        $products = [];
        $count = 0;
        $total = 0.0;
        $paid = 0.0;
        $cost = 0.0;
        $discount = 0.0;
        $admin = auth()->user()?->role === 'admin'; // profit shudhu admin
        foreach ($base()->select(['id', 'items', 'total', 'discount', 'paid', 'cost'])->lazyById(500) as $sale) {
            $count++;
            $total += $sale->total;
            $paid += $sale->paid;
            $cost += $sale->cost;
            $discount += $sale->discount;
            foreach ($sale->items as $i) {
                $row = $products[$i['id']] ?? ['name' => $i['name'], 'qty' => 0, 'amount' => 0.0, 'profit' => 0.0];
                $row['profit'] += ($i['price'] - ($i['cost'] ?? 0)) * $i['qty'];
                $row['qty']    += $i['qty'];
                $row['amount'] += $i['price'] * $i['qty'];
                $products[$i['id']] = $row;
            }
        }
        $products = collect($products)->sortByDesc('amount')->values();
        $bought = (float) Expense::whereHas('category', fn ($q) => $q->where('name', 'Shop Stock'))
            ->whereBetween('expense_date', [$from, $to])->sum('amount');

        $page = $base()->orderBy('id')->paginate($perPage)->withQueryString();
        $rows = $page->getCollection()->map(fn ($s) => [
            $s->created_at->timezone('Asia/Dhaka')->format('d M Y, g:i A'),
            implode(', ', array_map(fn ($i) => $i['name'] . ' × ' . $i['qty'], $s->items)),
            ucfirst($s->payment_method),
            $s->customer_name ? $s->customer_name . ' · ' . $s->customer_phone : '—',
            $s->sold_by ?: '—',
            $this->money($s->discount),
            $this->money($s->total),
            $this->money($s->paid),
            $this->money($s->total - $s->paid),
        ])->all();

        return [
            'landscape' => false,
            'filters'   => array_filter(['Payment' => $pay ? ucfirst($pay) : null]),
            'cards'     => [
                ['Total sales', $this->money($total)],
                ['Discount given', $this->money($discount)],
                ...($admin ? [['Profit', $this->money($total - $cost, true)]] : []),
                ['Received', $this->money($paid)],
                ['Due (not paid yet)', $this->money($total - $paid)],
                ['Number of sales', $count],
                ['Items sold', (int) $products->sum('qty')],
                ['Stock bought (in Expenses)', $this->money($bought)],
            ],
            'blocks'    => $products->isEmpty() ? [] : [[
                'title' => $discount > 0 ? 'Sales by product (before discount)' : 'Sales by product',
                'cols'  => [['Product'], ['Quantity', 'r'], ['Amount', 'r'], ...($admin ? [['Profit', 'r']] : [])],
                'rows'  => $products->map(fn ($p) => [$p['name'], $p['qty'], $this->money($p['amount']), ...($admin ? [$this->money($p['profit'], true)] : [])])->all(),
            ]],
            'cols'      => [['Date & time'], ['Items'], ['Payment'], ['Customer'], ['Sold by'], ['Discount', 'r'], ['Amount', 'r'], ['Paid', 'r'], ['Due', 'r']],
            'rows'      => $rows,
            'foot'      => [
                ['Total sales (all pages)', $this->money($total)],
                ['Total discount', $this->money($discount)],
                ['Total due', $this->money($total - $paid)],
                ...($admin ? [['Total profit', $this->money($total - $cost, true)]] : []),
            ],
            'paginator' => $page,
        ];
    }

    /** Customer onujayi confirmed booking er hisab (ek number = ek row) */
    private function customers(string $from, string $to, int $perPage): array
    {
        $base = fn () => Booking::where('status', 'confirmed')->whereBetween('booking_date', [$from, $to]);

        $page = $base()
            ->selectRaw('customer_phone, MAX(customer_name) name, COUNT(*) c, SUM(price) t, SUM(paid_amount) p, SUM(due_amount) d, MAX(booking_date) last')
            ->groupBy('customer_phone')->orderByDesc('p')->orderBy('customer_phone')
            ->paginate($perPage)->withQueryString();

        $sum = $base()->selectRaw('COUNT(DISTINCT customer_phone) n, COUNT(*) c, COALESCE(SUM(paid_amount),0) p, COALESCE(SUM(due_amount),0) d')->first();

        $n = ($page->currentPage() - 1) * $perPage;
        $rows = collect($page->items())->values()->map(fn ($x, $k) => [
            $n + $k + 1, $x->name, $x->customer_phone, (int) $x->c, Carbon::parse($x->last)->format('d M Y'),
            $this->money($x->t), $this->money($x->p), $this->money($x->d),
        ])->all();

        return [
            'landscape' => false,
            'filters'   => [],
            'cards'     => [
                ['Customers', (int) $sum->n],
                ['Confirmed bookings', (int) $sum->c],
                ['Collected', $this->money($sum->p)],
                ['Due', $this->money($sum->d)],
            ],
            'cols'      => [['#', 'n'], ['Customer'], ['Phone'], ['Bookings', 'r'], ['Last booking'], ['Total', 'r'], ['Paid', 'r'], ['Due', 'r']],
            'rows'      => $rows,
            'foot'      => [['Collected (all pages)', $this->money($sum->p)], ['Due (all pages)', $this->money($sum->d)]],
            'paginator' => $page,
        ];
    }

    /** Due ba discount ache emon confirmed booking ($column = due_amount / discount_amount) */
    private function bookingMoney(Request $request, string $from, string $to, int $perPage, string $column): array
    {
        $ground = (int) $request->query('ground_id') ?: null;

        $base = fn () => Booking::where('status', 'confirmed')->whereBetween('booking_date', [$from, $to])
            ->where($column, '>', 0)
            ->when($ground, fn ($q, $v) => $q->where('ground_id', $v));

        $page = $base()->with(['slot:id,start_time,end_time', 'ground:id,name'])
            ->orderBy('booking_date')->orderBy('id')
            ->paginate($perPage)->withQueryString();

        $sum = $base()->selectRaw('COUNT(*) c, COALESCE(SUM(price),0) t, COALESCE(SUM(paid_amount),0) p, COALESCE(SUM(due_amount),0) d, COALESCE(SUM(discount_amount),0) x')->first();
        $isDue = $column === 'due_amount';

        $n = ($page->currentPage() - 1) * $perPage;
        $rows = $page->getCollection()->values()->map(fn ($b, $k) => [
            $n + $k + 1,
            $b->booking_date->format('d M Y'),
            $b->booking_code,
            $b->customer_name,
            $b->customer_phone,
            $b->ground->name ?? '—',
            $b->slot ? $this->t($b->slot->start_time) . ' – ' . $this->t($b->slot->end_time) : '—',
            ...($isDue
                ? [$this->money($b->price), $this->money($b->paid_amount), $this->money($b->due_amount)]
                : [$this->money($b->price + $b->discount_amount), $this->money($b->discount_amount), $this->money($b->price)]),
        ])->all();

        $total = $isDue ? $sum->d : $sum->x;

        return [
            'landscape' => false,
            'filters'   => array_filter(['Ground' => $ground ? Ground::whereKey($ground)->value('name') : null]),
            'cards'     => [
                ['Bookings', (int) $sum->c],
                [$isDue ? 'Total due' : 'Total discount', $this->money($total)],
                ['Collected', $this->money($sum->p)],
            ],
            'cols'      => [['#', 'n'], ['Date'], ['Code'], ['Customer'], ['Phone'], ['Ground'], ['Time'],
                ...($isDue ? [['Price', 'r'], ['Paid', 'r'], ['Due', 'r']] : [['Regular', 'r'], ['Discount', 'r'], ['Price', 'r']])],
            'rows'      => $rows,
            'foot'      => [[($isDue ? 'Total due' : 'Total discount') . ' (all pages)', $this->money($total)]],
            'paginator' => $page,
        ];
    }

    /* ======================= helpers ======================= */

    private function date(?string $v, Carbon $default): string
    {
        if ($v && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            try {
                return Carbon::createFromFormat('Y-m-d', $v)->toDateString();
            } catch (\Throwable $e) {
            }
        }

        return $default->toDateString();
    }

    private function money($n, bool $signed = false): string
    {
        $n = (float) $n;
        $s = '৳ ' . number_format(abs($n), $n == floor($n) ? 0 : 2);

        return $n < 0 ? '-' . $s : $s;
    }

    private function t($time): string
    {
        $p = explode(':', substr((string) $time, 0, 5));
        $h = (int) ($p[0] ?? 0);

        return (($h % 12) ?: 12) . ':' . str_pad((string) ((int) ($p[1] ?? 0)), 2, '0', STR_PAD_LEFT) . ' ' . ($h % 24 >= 12 ? 'PM' : 'AM');
    }
}
