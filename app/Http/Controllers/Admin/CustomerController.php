<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Offer;
use App\Models\Setting;
use App\Models\SmsSetting;
use App\Services\SmsService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CustomerController extends Controller
{
    /** Ek request e koyta SMS (shared hosting e timeout na howar jonno) */
    private const BATCH = 5;

    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));

        $customers = Customer::query()
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")))
            ->orderByDesc('updated_at')->orderByDesc('id')
            ->paginate(25, ['id', 'name', 'phone', 'updated_at'])->withQueryString();

        $site = Setting::get('site_name', config('app.name'));
        $offer = $request->query('offer') ? Offer::with('ground:id,name')->find((int) $request->query('offer')) : null;

        $message = $offer
            ? "{$site}: {$offer->percent}% OFF on {$offer->dateLabel()}"
                . ($offer->start_time ? " ({$offer->timeLabel()})" : '')
                . ($offer->ground ? " at {$offer->ground->name}" : '')
                . '. Book now: ' . route('home')
            : "{$site}: Book your slot today! " . route('home');

        $config = SmsSetting::first();

        return Inertia::render('Admin/Customers/Index', [
            'customers' => $customers,
            'total'     => Customer::count(),
            'filters'   => ['search' => $search],
            'message'   => $message,
            'fromOffer' => (bool) $offer,
            'smsReady'  => (bool) ($config && $config->url),
        ]);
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
