<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Ground;
use App\Models\Offer;
use App\Models\Setting;
use App\Models\SmsSetting;
use App\Services\SmsService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CustomerController extends Controller
{
    /** Ek request e koyta SMS (shared hosting e timeout na howar jonno) */
    private const BATCH = 5;

    private const PER_PAGE = [10, 25, 50, 100];

    public function index(Request $request)
    {
        $date = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';
        $filters = [
            'search'   => trim((string) $request->query('search', '')),
            'ground'   => (int) $request->query('ground') ?: '',
            'from'     => $date($request->query('from')),
            'to'       => $date($request->query('to')),
            'sort'     => $request->query('sort') === 'name' ? 'name' : 'recent',
            'per_page' => in_array((int) $request->query('per_page'), self::PER_PAGE, true) ? (int) $request->query('per_page') : 25,
        ];
        ['search' => $search, 'ground' => $ground, 'from' => $from, 'to' => $to] = $filters;

        $customers = Customer::query()
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")))
            // ground / date filter: oi somoye confirmed booking ache emon customer
            ->when($ground || $from || $to, fn ($q) => $q->whereExists(fn ($b) => $b->selectRaw('1')->from('bookings')
                ->whereColumn('bookings.customer_phone', 'customers.phone')
                ->where('bookings.tenant_id', \App\Support\Tenancy::id())
                ->where('bookings.status', 'confirmed')
                ->when($ground, fn ($x) => $x->where('bookings.ground_id', $ground))
                ->when($from, fn ($x) => $x->whereDate('bookings.booking_date', '>=', $from))
                ->when($to, fn ($x) => $x->whereDate('bookings.booking_date', '<=', $to))))
            ->when($filters['sort'] === 'name', fn ($q) => $q->orderBy('name'), fn ($q) => $q->orderByDesc('updated_at'))
            ->orderByDesc('id')
            ->paginate($filters['per_page'], ['id', 'name', 'phone'])->withQueryString();

        // shudhu ei page er number gulor hisab (ekta query)
        $stats = Booking::where('status', 'confirmed')
            ->whereIn('customer_phone', $customers->getCollection()->pluck('phone'))
            ->selectRaw('customer_phone, COUNT(*) c, MAX(booking_date) last')
            ->groupBy('customer_phone')->get()->keyBy('customer_phone');

        $customers->through(fn ($c) => [
            'id'    => $c->id,
            'name'  => $c->name,
            'phone' => $c->phone,
            'count' => (int) ($stats[$c->phone]->c ?? 0),
            'last'  => isset($stats[$c->phone]) ? Carbon::parse($stats[$c->phone]->last)->format('d M Y') : '—',
        ]);

        $templates = $this->templates();
        $picked = ($request->query('offer') ? $templates->firstWhere('id', (int) $request->query('offer')) : null) ?? $templates->first();
        $config = SmsSetting::first();

        return Inertia::render('Admin/Customers/Index', [
            'customers' => $customers,
            'total'     => Customer::count(),
            'filters'   => $filters,
            'grounds'   => Ground::orderBy('name')->get(['id', 'name']),
            'templates' => $templates,
            'picked'    => $picked['id'],
            'smsReady'  => (bool) ($config && $config->url),
        ]);
    }

    /** Offer SMS er ready message (cholche / asche emon offer), sathe ekta sadharon message */
    private function templates()
    {
        $site = Setting::get('site_name', config('app.name'));
        $url = route('home');

        return Offer::with('ground:id,name')
            ->where('is_active', true)
            ->whereDate('end_date', '>=', Carbon::now('Asia/Dhaka')->toDateString())
            ->orderBy('start_date')->limit(20)->get()
            ->map(fn (Offer $o) => [
                'id'    => $o->id,
                'label' => "{$o->percent}% OFF · {$o->dateLabel()}" . ($o->title ? " · {$o->title}" : ''),
                'text'  => implode("\n", array_filter([
                    strtoupper($o->title ?: 'Special Offer') . "! {$o->percent}% OFF at {$site}",
                    "Date: {$o->dateLabel()}",
                    'Time: ' . ($o->timeLabel() ?: 'All day'),
                    $o->ground ? "Ground: {$o->ground->name}" : null,
                    "Book now: {$url}",
                ])),
            ])
            ->push(['id' => 0, 'label' => 'General message', 'text' => "Game time! Book your slot at {$site}.\nBook now: {$url}"])
            ->values();
    }

    /** Browser bar bar call kore, prottek bar porer kichu number e SMS jay */
    public function sms(Request $request)
    {
        $data = $request->validate([
            'message'  => ['required', 'string', 'max:500'],
            'after_id' => ['required', 'integer', 'min:0'],
        ]);

        $config = SmsSetting::first();
        if (! $config || ! $config->url) {
            return response()->json(['message' => 'Set up SMS Alerts first.'], 422);
        }

        @set_time_limit(120);
        $batch = Customer::where('id', '>', $data['after_id'])->orderBy('id')->limit(self::BATCH)->get(['id', 'phone']);

        $sent = 0;
        $error = '';
        foreach ($batch as $customer) {
            [$ok, $body] = SmsService::send($config, $customer->phone, $data['message']);
            $ok ? $sent++ : $error = mb_substr($body, 0, 160);
        }

        return response()->json([
            'sent'   => $sent,
            'failed' => $batch->count() - $sent,
            'next'   => (int) ($batch->last()->id ?? $data['after_id']),
            'done'   => $batch->count() < self::BATCH,
            'error'  => $error,
        ]);
    }
}
