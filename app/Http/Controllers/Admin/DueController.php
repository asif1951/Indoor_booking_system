<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\ShopSale;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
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
        $canEdit = $request->user()->role === 'admin';

        // "Paid / Collected" tab (admin): shudhu nijer query chole, due er query na
        if ($canEdit && $request->query('tab') === 'paid') {
            return Inertia::render('Admin/Dues/Index', [
                'tab' => 'paid', 'canEdit' => true, 'paid' => $this->paidList($search),
                'filters' => ['search' => $search],
            ]);
        }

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
                SUM(price) total, SUM(paid_amount) paid, SUM(due_amount) due, SUM(discount_amount) discount,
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
                'discount' => (float) $g->discount,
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
            'tab'          => 'due',
            'canEdit'      => $canEdit,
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

    /**
     * Due collect (chaile discount soho). Discount dile row er price kome jay, tai due / report / voucher
     * sob nijei mile. Discount age boshe, tarpor taka joma (earliest row age).
     */
    public function collect(Request $request, Booking $booking)
    {
        $data = $request->validate([
            'amount'   => ['nullable', 'numeric', 'min:0'],
            'discount' => ['nullable', 'numeric', 'min:0'],
        ]);

        if ((float) ($data['amount'] ?? 0) <= 0 && (float) ($data['discount'] ?? 0) <= 0) {
            return back()->withErrors(['amount' => 'Enter an amount or a discount.']);
        }

        $group = $this->group($booking);

        $left = round((float) ($data['amount'] ?? 0), 2);
        $off = round((float) ($data['discount'] ?? 0), 2);
        $taken = 0.0;
        $given = 0.0;

        DB::transaction(function () use ($group, &$left, &$off, &$taken, &$given) {
            $rows = Booking::whereIn('id', $group->pluck('id'))->orderBy('id')->lockForUpdate()->get();
            $dueOf = fn ($row) => max(0, round((float) $row->price - (float) $row->paid_amount, 2));

            if ($off > round($rows->sum($dueOf), 2)) {
                throw ValidationException::withMessages(['discount' => 'Discount cannot be more than the due.']);
            }

            foreach ($rows as $row) {
                $due = $dueOf($row);
                $cut = min($due, $off);
                $pay = min(round($due - $cut, 2), $left);
                if ($cut <= 0 && $pay <= 0) {
                    continue;
                }
                $row->price = round((float) $row->price - $cut, 2);
                $row->discount_amount = round((float) $row->discount_amount + $cut, 2);
                $row->paid_amount = round((float) $row->paid_amount + $pay, 2);
                $row->save();
                $off   = round($off - $cut, 2);
                $given = round($given + $cut, 2);
                $left  = round($left - $pay, 2);
                $taken = round($taken + $pay, 2);
            }
        });

        if ($taken <= 0 && $given <= 0) {
            return back()->withErrors(['amount' => 'No due left on this booking.']);
        }

        $tk = fn (float $n) => '৳' . rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');

        return back()->with('success', 'Collected ' . $tk($taken) . ($given > 0 ? ' with ' . $tk($given) . ' discount' : '') . '.');
    }

    /**
     * Admin: bhul collect / discount thik kora. Notun discount ar paid puro group er jonno ashe,
     * row gulo te abar bhag hoy. price + discount_amount = ashol dam, tai ta kokhono harae na.
     */
    public function adjust(Request $request, Booking $booking)
    {
        abort_unless($booking->status === 'confirmed', 404);

        $data = $request->validate([
            'discount' => ['required', 'numeric', 'min:0'],
            'paid'     => ['required', 'numeric', 'min:0'],
            'note'     => ['nullable', 'string', 'max:200'],
        ]);
        $ids = $this->group($booking)->pluck('id');

        DB::transaction(function () use ($data, $ids, $request) {
            $rows = Booking::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            $full = fn ($row) => round((float) $row->price + (float) $row->discount_amount, 2);

            $total    = round($rows->sum($full), 2);
            $discount = round((float) $data['discount'], 2);
            $paid     = round((float) $data['paid'], 2);
            $oldDiscount = round($rows->sum(fn ($r) => (float) $r->discount_amount), 2);
            $oldPaid     = round($rows->sum(fn ($r) => (float) $r->paid_amount), 2);

            if ($discount > $total) {
                throw ValidationException::withMessages(['discount' => 'Discount cannot be more than the total.']);
            }
            if ($paid > round($total - $discount, 2)) {
                throw ValidationException::withMessages(['paid' => 'Paid cannot be more than total minus discount.']);
            }
            if ($discount === $oldDiscount && $paid === $oldPaid) {
                throw ValidationException::withMessages(['paid' => 'Nothing was changed.']);
            }

            $off = $discount;
            $left = $paid;
            foreach ($rows as $row) {
                $amount = $full($row);
                $cut = min($amount, $off);
                $price = round($amount - $cut, 2);
                $pay = min($price, $left);
                $row->price = $price;
                $row->discount_amount = $cut;
                $row->paid_amount = $pay;
                $row->save();
                $off  = round($off - $cut, 2);
                $left = round($left - $pay, 2);
            }

            DB::table('booking_payment_edits')->insert([
                'booking_id'   => $rows->first()->id,
                'edited_by'    => $request->user()->name,
                'old_discount' => $oldDiscount,
                'old_paid'     => $oldPaid,
                'new_discount' => $discount,
                'new_paid'     => $paid,
                'note'         => $data['note'] ?? null,
                'created_at'   => now(),
                'updated_at'   => now(),
            ]);
        });

        return back()->with('success', 'Payment updated.');
    }

    /** Ek payment group er sob confirmed row */
    private function group(Booking $booking)
    {
        $group = $booking->transaction_id
            ? Booking::where('transaction_id', $booking->transaction_id)
                ->where('customer_phone', $booking->customer_phone)
                ->where('payment_method', $booking->payment_method)
                ->whereDate('booking_date', Carbon::parse($booking->booking_date)->toDateString())
                ->where('status', 'confirmed')->orderBy('id')->get()
            : collect([$booking]);

        return $group->isEmpty() ? collect([$booking]) : $group;
    }

    /** Taka / discount ache emon confirmed booking, shesh je ta bodlechhe ta age */
    private function paidList(string $search)
    {
        $groups = Booking::query()
            ->where('status', 'confirmed')
            ->where(fn ($q) => $q->where('paid_amount', '>', 0)->orWhere('discount_amount', '>', 0))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('customer_name', 'like', "%{$search}%")
                ->orWhere('customer_phone', 'like', "%{$search}%")
                ->orWhere('booking_code', 'like', "%{$search}%")))
            ->selectRaw(self::GROUP . ' AS gk, MAX(id) last_id')
            ->groupBy('gk')
            ->orderByRaw('MAX(updated_at) DESC')->orderByDesc('last_id')
            ->paginate(20)->withQueryString();

        // search e ekta row mille o puro group er hisab dekhate hobe
        $heads = Booking::whereIn('id', $groups->getCollection()->pluck('last_id'))->get()->keyBy('id');
        $rows = $heads->map(fn ($b) => $this->group($b));
        $all = $rows->flatten(1);
        $all = \Illuminate\Database\Eloquent\Collection::make($all)->load('slot:id,start_time,end_time', 'ground:id,name');
        $edits = DB::table('booking_payment_edits')->whereIn('booking_id', $all->pluck('id'))->orderByDesc('id')->get();

        $groups->getCollection()->transform(function ($g) use ($rows, $edits) {
            $gr = $rows[(int) $g->last_id]->sortBy(fn ($b) => $b->slot?->start_time)->values();
            $b = $gr->first();
            $e = $edits->whereIn('booking_id', $gr->pluck('id')->all())->first();
            $price = (float) $gr->sum(fn ($x) => (float) $x->price);
            $discount = (float) $gr->sum(fn ($x) => (float) $x->discount_amount);
            $paid = (float) $gr->sum(fn ($x) => (float) $x->paid_amount);

            return [
                'id'       => (int) $g->last_id,
                'name'     => $b->customer_name,
                'phone'    => $b->customer_phone,
                'date'     => $b->booking_date->toDateString(),
                'ground'   => $b->ground?->name,
                'start'    => $b->slot?->start_time,
                'end'      => $gr->last()->slot?->end_time,
                'total'    => round($price + $discount, 2),
                'discount' => round($discount, 2),
                'paid'     => round($paid, 2),
                'due'      => round($price - $paid, 2),
                'edit'     => $e ? [
                    'by' => $e->edited_by,
                    'at' => Carbon::parse($e->created_at)->timezone('Asia/Dhaka')->format('d M, g:i A'),
                    'old_discount' => (float) $e->old_discount, 'new_discount' => (float) $e->new_discount,
                    'old_paid' => (float) $e->old_paid, 'new_paid' => (float) $e->new_paid,
                    'note' => $e->note,
                ] : null,
            ];
        });

        return $groups;
    }
}
