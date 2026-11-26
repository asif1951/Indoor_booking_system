<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Income;
use App\Models\ManageSports;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

class IncomeController extends Controller
{
    public function index(Request $request)
    {
        $now   = Carbon::now('Asia/Dhaka');
        $today = $now->toDateString();

        $from = $this->parseDate($request->query('from')) ?? $now->copy()->startOfMonth()->toDateString();
        $to   = $this->parseDate($request->query('to'))   ?? $now->copy()->endOfMonth()->toDateString();

        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        // ---------- Booking income (shudhu confirmed booking) ----------
        $bookingBase = Booking::where('status', 'confirmed')
            ->whereDate('booking_date', '>=', $from)
            ->whereDate('booking_date', '<=', $to);

        $bookingTotal = (float) (clone $bookingBase)->sum('price');
        $bookingCount = (int) (clone $bookingBase)->count();

        $bySport = (clone $bookingBase)
            ->selectRaw('sport_id, COUNT(*) as cnt, SUM(price) as total')
            ->groupBy('sport_id')
            ->get();

        $sportNames = ManageSports::whereIn('id', $bySport->pluck('sport_id')->filter()->all())
            ->pluck('name', 'id');

        $payments = (clone $bookingBase)
            ->selectRaw('payment_method, COUNT(*) as cnt, SUM(price) as total')
            ->groupBy('payment_method')
            ->get()
            ->map(fn ($r) => [
                'label' => $r->payment_method ? ucfirst($r->payment_method) : 'Not set',
                'count' => (int) $r->cnt,
                'total' => (float) $r->total,
            ])
            ->sortByDesc('total')
            ->values()
            ->all();

        // ---------- Other income (admin nijer add kora) ----------
        $incomeBase = Income::whereBetween('income_date', [$from, $to]);

        $otherTotal = (float) (clone $incomeBase)->sum('amount');
        $otherCount = (int) (clone $incomeBase)->count();

        $bySource = (clone $incomeBase)
            ->selectRaw('source, COUNT(*) as cnt, SUM(amount) as total')
            ->groupBy('source')
            ->get();

        // ---------- Kun kun khat teke income (combined) ----------
        $breakdown = collect();

        foreach ($bySport as $r) {
            $name = $r->sport_id ? ($sportNames[$r->sport_id] ?? 'Unknown sport') : 'General';
            $breakdown->push([
                'label' => 'Booking · ' . $name,
                'type'  => 'booking',
                'count' => (int) $r->cnt,
                'total' => (float) $r->total,
            ]);
        }

        foreach ($bySource as $r) {
            $breakdown->push([
                'label' => $r->source,
                'type'  => 'other',
                'count' => (int) $r->cnt,
                'total' => (float) $r->total,
            ]);
        }

        $incomes = $incomeBase
            ->orderByDesc('income_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('Admin/Income/Index', [
            'today'     => $today,
            'filters'   => ['from' => $from, 'to' => $to],
            'summary'   => [
                'total'         => $bookingTotal + $otherTotal,
                'booking_total' => $bookingTotal,
                'booking_count' => $bookingCount,
                'other_total'   => $otherTotal,
                'other_count'   => $otherCount,
            ],
            'breakdown' => $breakdown->sortByDesc('total')->values()->all(),
            'payments'  => $payments,
            'incomes'   => $incomes,
            'sources'   => Income::select('source')->distinct()->orderBy('source')->pluck('source'),
        ]);
    }

    public function store(Request $request)
    {
        Income::create($this->validated($request));

        return back()->with('success', 'Income added.');
    }

    public function update(Request $request, Income $income)
    {
        $income->update($this->validated($request));

        return back()->with('success', 'Income updated.');
    }

    public function destroy(Income $income)
    {
        $income->delete();

        return back()->with('success', 'Income deleted.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'source'      => ['required', 'string', 'max:100'],
            'title'       => ['nullable', 'string', 'max:150'],
            'amount'      => ['required', 'numeric', 'min:0'],
            'income_date' => ['required', 'date_format:Y-m-d'],
            'note'        => ['nullable', 'string', 'max:1000'],
        ]);
    }

    private function parseDate($value): ?string
    {
        if (! $value) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', (string) $value)->toDateString();
        } catch (\Throwable $e) {
            return null;
        }
    }
}