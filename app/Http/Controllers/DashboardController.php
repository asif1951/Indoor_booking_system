<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Expense;
use App\Models\Ground; // ✅ NEW
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB; // ✅ NEW
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $range = $request->input('range', 'month');
        $now   = now();

        [$from, $to] = match ($range) {
            'today'  => [$now->copy()->startOfDay(), $now->copy()->endOfDay()],
            'week'   => [$now->copy()->startOfWeek(), $now->copy()->endOfWeek()],
            'year'   => [$now->copy()->startOfYear(), $now->copy()->endOfYear()],
            'custom' => [
                Carbon::parse($request->input('from', $now->toDateString()))->startOfDay(),
                Carbon::parse($request->input('to', $now->toDateString()))->endOfDay(),
            ],
            default  => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
        };

        // Every query below is filtered by date range (and status) in the database.
        $inRange   = fn () => Booking::whereBetween('booking_date', [$from->toDateString(), $to->toDateString()]);
        $confirmed = fn () => $inRange()->where('status', 'confirmed');
        $pending   = fn () => $inRange()->where('status', 'pending');

        // ✅ Expense query (date range filtered)
        $expensesInRange = fn () => Expense::whereBetween('expense_date', [$from->toDateString(), $to->toDateString()]);

        // ✅ NEW: Other income query (incomes table, date range filtered)
        $incomesInRange = fn () => \App\Support\Tenancy::table('incomes')->whereBetween('income_date', [$from->toDateString(), $to->toDateString()]);

        // Chart (confirmed only): month-wise if range > 62 days, otherwise day-wise.
        $byMonth = $from->diffInDays($to) > 62;
        $chart = $confirmed()
            ->selectRaw('DATE_FORMAT(booking_date, ?) as period, COUNT(*) as bookings, SUM(paid_amount) as revenue', [
                $byMonth ? '%Y-%m' : '%Y-%m-%d',
            ])
            ->groupBy('period')
            ->orderBy('period')
            ->get()
            ->map(fn ($r) => [
                'label'    => Carbon::parse($r->period . ($byMonth ? '-01' : ''))->format($byMonth ? 'M Y' : 'd M'),
                'bookings' => (int) $r->bookings,
                'revenue'  => (float) $r->revenue,
            ])
            ->values();

        // ✅ Sport-wise booking counts
        $sportCounts = $inRange()
            ->whereNotNull('sport_id')
            ->selectRaw('sport_id, COUNT(*) as total,
                SUM(CASE WHEN status = "pending" THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN status = "confirmed" THEN 1 ELSE 0 END) as confirmed,
                SUM(CASE WHEN status = "cancelled" THEN 1 ELSE 0 END) as cancelled')
            ->groupBy('sport_id')
            ->get()
            ->map(function ($row) {
                $sport = \App\Models\ManageSports::find($row->sport_id);
                return [
                    'sport_id'  => $row->sport_id,
                    'name'      => $sport?->name ?? 'Unknown',
                    'total'     => (int) $row->total,
                    'pending'   => (int) $row->pending,
                    'confirmed' => (int) $row->confirmed,
                    'cancelled' => (int) $row->cancelled,
                ];
            })
            ->sortByDesc('total')
            ->values()
            ->toArray();

        // ✅ NEW: Ground-wise booking counts (sportCounts er moto same date range + same status rule)
        $groundNames = Ground::pluck('name', 'id');

        $groundCounts = $inRange()
            ->whereNotNull('ground_id')
            ->selectRaw('ground_id, COUNT(*) as total,
                SUM(CASE WHEN status = "pending" THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN status = "confirmed" THEN 1 ELSE 0 END) as confirmed,
                SUM(CASE WHEN status = "cancelled" THEN 1 ELSE 0 END) as cancelled')
            ->groupBy('ground_id')
            ->get()
            ->map(fn ($row) => [
                'ground_id' => (int) $row->ground_id,
                'name'      => $groundNames[$row->ground_id] ?? 'Unknown',
                'total'     => (int) $row->total,
                'pending'   => (int) $row->pending,
                'confirmed' => (int) $row->confirmed,
                'cancelled' => (int) $row->cancelled,
            ])
            ->sortByDesc('total')
            ->values()
            ->toArray();

        // ✅ Expense stats (total + this month + by category)
        $totalExpense = (float) $expensesInRange()->sum('amount');
        $expenseCount = $expensesInRange()->count();

        $dueStats = ! \App\Support\Tenancy::can('dues') ? ['due' => 0, 'persons' => 0] : [
            'due'     => (float) Booking::where('due_amount', '>', 0)->where('status', 'confirmed')->sum('due_amount'),
            'persons' => \App\Http\Controllers\Admin\DueController::personCount(),
        ];

        // ✅ NEW: Other income stats (this period)
        $otherIncome      = (float) $incomesInRange()->sum('amount');
        $otherIncomeCount = $incomesInRange()->count();

        // ✅ NEW: Booking revenue (this period) + total income
        $bookingRevenue = (float) $confirmed()->sum('paid_amount');
        $totalIncome    = $bookingRevenue + $otherIncome;

        $thisMonthExpense = (float) Expense::whereMonth('expense_date', $now->month)
            ->whereYear('expense_date', $now->year)
            ->sum('amount');

        // ✅ NEW: All-time income = confirmed bookings + other incomes
        $isManager = auth()->user()?->role === 'manager';
        $allTimeBookingRevenue = (float) Booking::where('status', 'confirmed')->sum('paid_amount');
        $allTimeOtherIncome    = (float) \App\Support\Tenancy::table('incomes')->sum('amount');
        $totalRevenueAllTime   = $allTimeBookingRevenue + $allTimeOtherIncome;
        $totalExpenseAllTime   = (float) Expense::sum('amount');

        // ✅ Expense by category (for chart / breakdown)
        $expenseByCategory = $expensesInRange()
            ->selectRaw('expense_category_id, COUNT(*) as total, SUM(amount) as amount')
            ->groupBy('expense_category_id')
            ->with('category:id,name,icon,color')
            ->get()
            ->map(fn ($r) => [
                'expense_category_id' => $r->expense_category_id,
                'name'                => $r->category?->name ?? 'Unknown',
                'icon'                => $r->category?->icon,
                'color'               => $r->category?->color,
                'total'               => (int) $r->total,
                'amount'              => (float) $r->amount,
            ])
            ->sortByDesc('amount')
            ->values()
            ->toArray();

        return Inertia::render('Dashboard', [
            'filters' => [
                'range' => $range,
                'from'  => $from->toDateString(),
                'to'    => $to->toDateString(),
            ],

            // Income and bookings count confirmed only. Pending is reported separately.
            'periodStats' => [
                'bookings'     => $confirmed()->count(),
                'revenue'      => $bookingRevenue,
                'pending'      => (float) $pending()->sum('price'),
                'pendingCount' => $pending()->count(),
                'cancelled'    => $inRange()->where('status', 'cancelled')->count(),

                // ✅ NEW: Other income (incomes table) + total income (this period)
                'otherIncome'      => $otherIncome,
                'otherIncomeCount' => $otherIncomeCount,
                'totalIncome'      => $totalIncome,

                // ✅ Expenses (this period)
                'totalExpense'  => $totalExpense,
                'expenseCount'  => $expenseCount,

                // ✅ Net Profit = Confirmed Revenue + Other Income - Total Expense (this period)
                'netProfit'     => $isManager ? 0 : $totalIncome - $totalExpense,

                // Total pending across all dates (ignores the selected range).
                'totalPending'      => (float) Booking::where('status', 'pending')->sum('price'),
                'totalPendingCount' => Booking::where('status', 'pending')->count(),

                // 💰 Due (confirmed booking er baki taka)
                'totalDue'    => $dueStats['due'],
                'dueCount'    => $dueStats['persons'],

                // ✅ All-time summary
                'allTimeRevenue' => $isManager ? 0 : $totalRevenueAllTime,
                'allTimeExpense' => $isManager ? 0 : $totalExpenseAllTime,
                'allTimeProfit'  => $isManager ? 0 : $totalRevenueAllTime - $totalExpenseAllTime,
                'thisMonthExpense' => $thisMonthExpense,
            ],

            'quick' => [
                'today' => $this->summary($now->copy()->startOfDay(), $now->copy()->endOfDay()),
                'week'  => $this->summary($now->copy()->startOfWeek(), $now->copy()->endOfWeek()),
                'month' => $this->summary($now->copy()->startOfMonth(), $now->copy()->endOfMonth()),
                'year'  => $this->summary($now->copy()->startOfYear(), $now->copy()->endOfYear()),
            ],

            // 🥤 Shop er hisab (upor er period onujayi)
            'shop' => \App\Support\Tenancy::can('shop') ? \App\Services\ShopStats::overview($from->toDateString(), $to->toDateString(), auth()->user()?->role === 'admin') : null,

            'chart' => $chart,

            // 👥 Website visitor counter (home page er footer er number gulo)
            'visitors' => app(\App\Services\VisitorCounter::class)->stats(),

            'sportCounts' => $sportCounts,

            // ✅ NEW: Ground-wise bookings (Bookings by ground chart)
            'groundCounts' => $groundCounts,

            // ✅ Expense categories breakdown
            'expenseByCategory' => $expenseByCategory,

            'statuses' => $inRange()
                ->selectRaw('status, COUNT(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status'),

            'payments' => $confirmed()
                ->selectRaw("COALESCE(payment_method, 'cash') as method, COUNT(*) as total, SUM(paid_amount) as revenue")
                ->groupBy('method')
                ->get()
                ->mapWithKeys(fn ($r) => [
                    $r->method => ['count' => (int) $r->total, 'revenue' => (float) $r->revenue],
                ]),

            'pendingList' => $pending()
                ->orderBy('booking_date')
                ->take(10)
                ->get(['id', 'customer_name', 'customer_phone', 'booking_code', 'booking_date', 'price', 'payment_method', 'transaction_id'])
                ->map(fn ($b) => array_merge($b->toArray(), ['booking_date' => $b->booking_date?->format('Y-m-d')])),

            'recent' => Booking::latest()->take(6)->get([
                'id', 'customer_name', 'booking_code', 'booking_date', 'price', 'status', 'payment_method',
            ])->map(fn ($b) => array_merge($b->toArray(), ['booking_date' => $b->booking_date?->format('Y-m-d')])),
        ]);
    }

    private function summary($from, $to): array
    {
        $base = fn () => Booking::whereBetween('booking_date', [$from->toDateString(), $to->toDateString()]);

        // ✅ NEW: other income in the same range
        $otherIncome = (float) \App\Support\Tenancy::table('incomes')
            ->whereBetween('income_date', [$from->toDateString(), $to->toDateString()])
            ->sum('amount');

        return [
            'bookings'     => $base()->where('status', 'confirmed')->count(),
            // ✅ CHANGED: revenue now = confirmed bookings + other income
            'revenue'      => (float) $base()->where('status', 'confirmed')->sum('paid_amount') + $otherIncome,
            'otherIncome'  => $otherIncome, // ✅ NEW
            'pending'      => (float) $base()->where('status', 'pending')->sum('price'),
            'pendingCount' => $base()->where('status', 'pending')->count(),
        ];
    }
}