<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\ShopSale;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * Due (baki taka) — advance diye booking korle baki taka ekhane thake.
 * Admin "Collect" na dewa porjonto due kome na (status change er moto manual).
 */
class DueController extends Controller
{
    /** Ek jon (ek payment group) = phone + date + payment method + transaction (na thakle booking id) */
    private const GROUP = "CONCAT_WS('|', customer_phone, booking_date, IFNULL(payment_method,''), IFNULL(transaction_id, CONCAT('#', id)))";

    /** Sidebar badge: koyjon er due ache (cancelled bad) */
    public static function personCount(): int
    {
        return (int) Booking::where('due_amount', '>', 0)->where('status', 'confirmed')
            ->selectRaw('COUNT(DISTINCT ' . self::GROUP . ') AS c')->value('c')
            + ShopSale::whereColumn('total', '>', 'paid')->distinct()->count('customer_phone');
    }

    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));

        $base = fn () => Booking::query()
            ->where('due_amount', '>', 0)->where('status', 'confirmed')
            ->when($search !== '', fn ($q) => $q->where(function ($w) use ($search) {
                $w->where('customer_name', 'like', "%{$search}%")
                  ->orWhere('customer_phone', 'like', "%{$search}%")
                  ->orWhere('booking_code', 'like', "%{$search}%");
            }));

        $sum = $base()->selectRaw('COUNT(DISTINCT ' . self::GROUP . ') persons, COALESCE(SUM(due_amount),0) due, COALESCE(SUM(paid_amount),0) paid, COALESCE(SUM(price),0) total')->first();

        // group onujayi paginate (DB te) — tarpor shudhu oi page er row gulo ana
        $groups = $base()
            ->selectRaw(self::GROUP . ' AS gk, MIN(customer_name) name, MIN(customer_phone) phone, MIN(booking_date) bdate,
                MIN(payment_method) method, MAX(id) last_id, GROUP_CONCAT(id) ids, COUNT(*) slots,
                SUM(price) total, SUM(paid_amount) paid, SUM(due_amount) due,
                0 has_pending')
            ->groupBy('gk')
            ->orderBy('bdate')->orderByDesc('last_id')
            ->paginate(20)->withQueryString();

        $ids = $groups->getCollection()->flatMap(fn ($g) => explode(',', $g->ids))->all();
        $rows = Booking::with('slot:id,start_time,end_time', 'ground:id,name')
            ->whereIn('id', $ids)->get(['id', 'recurring_slot_id', 'ground_id', 'booking_code'])->keyBy('id');

        $groups->getCollection()->transform(function ($g) use ($rows) {
            $gr = collect(explode(',', $g->ids))->map(fn ($id) => $rows[(int) $id] ?? null)->filter()
                ->sortBy(fn ($b) => $b->slot?->start_time)->values();
            $first = $gr->first()?->slot;
            $last  = $gr->last()?->slot;

            return [
                'id'       => (int) $g->last_id,
                'name'     => $g->name,
                'phone'    => $g->phone,
                'date'     => $g->bdate,
                'ground'   => $gr->first()?->ground?->name,
                'start'    => $first?->start_time,
                'end'      => $last?->end_time,
                'slots'    => (int) $g->slots,
                'method'   => $g->method,
                'code'     => $gr->first()?->booking_code,
                'total'    => (float) $g->total,
                'paid'     => (float) $g->paid,
                'due'      => (float) $g->due,
                'pending'  => (bool) $g->has_pending,
            ];
        });

        // 🥤 shop er baki, mobile number onujayi
        $open = ShopSale::whereColumn('total', '>', 'paid')
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('customer_name', 'like', "%{$search}%")
                ->orWhere('customer_phone', 'like', "%{$search}%")))
            ->orderByDesc('id')->get();
        $shopDues = $open->groupBy('customer_phone')->map(function ($sales, $phone) {
            $items = [];
            foreach ($sales as $s) {
                foreach ($s->items as $i) {
                    $items[$i['name']] = ($items[$i['name']] ?? 0) + $i['qty'];
                }
            }

            return [
                'phone' => (string) $phone,
                'name'  => $sales->first()->customer_name,
                'due'   => round($sales->sum(fn ($s) => $s->total - $s->paid), 2),
                'date'  => $sales->first()->created_at->timezone('Asia/Dhaka')->format('d M Y'),
                'items' => implode(', ', array_map(fn ($n, $q) => $n . ' × ' . $q, array_keys($items), $items)),
            ];
        })->sortByDesc('due')->values();

        return Inertia::render('Admin/Dues/Index', [
            'shopDues'     => $shopDues,
            'shopDueTotal' => (float) $shopDues->sum('due'),
            'dues'    => $groups,
            'summary' => [
                'persons' => (int) $sum->persons, 'due' => (float) $sum->due,
                'paid' => (float) $sum->paid, 'total' => (float) $sum->total,
            ],
            'filters' => ['search' => $search],
        ]);
    }

    /** Due collect: group er due e taka joma (earliest row age). Taka due er beshi hole due porjonto. */
    public function collect(Request $request, Booking $booking)
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
        ]);

        $group = $booking->transaction_id
            ? Booking::where('transaction_id', $booking->transaction_id)
                ->where('customer_phone', $booking->customer_phone)
                ->where('payment_method', $booking->payment_method)
                ->whereDate('booking_date', Carbon::parse($booking->booking_date)->toDateString())
                ->where('status', 'confirmed')->orderBy('id')->get()
            : collect([$booking]);

        if ($group->isEmpty()) {
            $group = collect([$booking]);
        }

        $left = round((float) $data['amount'], 2);
        $taken = 0.0;

        DB::transaction(function () use ($group, &$left, &$taken) {
            foreach (Booking::whereIn('id', $group->pluck('id'))->orderBy('id')->lockForUpdate()->get() as $row) {
                $due = round((float) $row->price - (float) $row->paid_amount, 2);
                if ($due <= 0 || $left <= 0) {
                    continue;
                }
                $pay = min($due, $left);
                $row->paid_amount = round((float) $row->paid_amount + $pay, 2);
                $row->save();
                $left  = round($left - $pay, 2);
                $taken = round($taken + $pay, 2);
            }
        });

        if ($taken <= 0) {
            return back()->withErrors(['amount' => 'No due left on this booking.']);
        }

        return back()->with('success', 'Collected ৳' . rtrim(rtrim(number_format($taken, 2, '.', ''), '0'), '.') . '.');
    }

}
