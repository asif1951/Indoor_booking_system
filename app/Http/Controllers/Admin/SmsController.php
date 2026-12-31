<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\SmsSetting;
use App\Services\SmsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class SmsController extends Controller
{
    public function index(Request $request)
    {
        $f = [
            'search' => mb_substr(preg_replace('/[^0-9]/', '', (string) $request->query('search', '')), 0, 15),
            'status' => in_array($request->query('status'), ['sent', 'failed'], true) ? $request->query('status') : '',
        ];
        $c = SmsSetting::current();

        $period = \App\Services\SmsStats::period($request->query('period'));

        return Inertia::render('Admin/Sms/Index', [
            'period'   => $period,
            'overview' => \App\Services\SmsStats::overview(\App\Support\Tenancy::id()),
            'history'  => \App\Services\SmsStats::history(\App\Support\Tenancy::id(), $period),
            'config' => [
                'enabled'   => (bool) $c->enabled,
                'provider'  => $c->provider,
                'method'    => $c->method,
                'url'       => $c->url,
                'sender_id' => $c->sender_id,
                'template'  => $c->template ?: SmsSetting::DEFAULT_TEMPLATE,
                'has_key'   => (bool) $c->api_key,   // key kokhono browser e pathai na
            ],
            'presets'  => SmsSetting::PRESETS,
            'sample'   => [
                'indoor' => Setting::get('site_name', config('app.name')),
                'phone'  => Setting::get('contact_phone', ''),
            ],
            'filters' => $f,
            'logs' => fn () => \App\Support\Tenancy::table('sms_logs')
                ->when($f['search'] !== '', fn ($q) => $q->where('phone', 'like', '%' . $f['search'] . '%'))
                ->when($f['status'], fn ($q, $v) => $q->where('status', $v))
                ->orderByDesc('id')->paginate(15, ['id', 'phone', 'message', 'status', 'response', 'created_at'])->withQueryString(),
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'enabled'   => ['required', 'boolean'],
            'provider'  => ['required', 'in:bulksmsbd,greenweb,custom'],
            'method'    => ['required', 'in:GET,POST'],
            'url'       => ['required', 'string', 'max:500', 'regex:#^https?://\S+$#i'],
            'api_key'   => ['nullable', 'string', 'max:500'],
            'sender_id' => ['nullable', 'string', 'max:40'],
            'template'  => ['required', 'string', 'max:500'],
        ]);

        $c = SmsSetting::first() ?? new SmsSetting();
        $key = $data['api_key'] ?? null;
        unset($data['api_key']);
        $c->fill($data);
        if ($key !== null && $key !== '') {
            $c->api_key = $key;       // khali rakhle purono key thake
        }
        $c->save();

        return back()->with('success', 'SMS settings saved.');
    }

    /** ON/OFF toggle sathe sathe save hoy (refresh korleo thake) */
    public function toggle(Request $request)
    {
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        $c = SmsSetting::current();
        $c->enabled = $data['enabled'];
        $c->save();

        return back();
    }

    public function test(Request $request)
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:20', 'regex:/^[0-9+\-\s()]{8,20}$/']]);
        $c = SmsSetting::first();
        if (! $c || ! $c->url) {
            return back()->withErrors(['phone' => 'Save the SMS settings first.']);
        }

        $msg = SmsService::renderOneSms($c->template ?: SmsSetting::DEFAULT_TEMPLATE, [
            'indoor' => Setting::get('site_name', config('app.name')),
            'date'   => now()->format('d M Y'),
            'start'  => '5:00 PM', 'end' => '6:00 PM',
            'phone'  => Setting::get('contact_phone', ''),
            'name'   => 'Test', 'code' => 'TEST',
            'paid'   => '500', 'due' => '500',
        ]);
        [$ok, $body] = SmsService::send($c, $data['phone'], $msg);

        return $ok
            ? back()->with('success', 'Test SMS sent. Provider reply: ' . mb_substr($body, 0, 120))
            : back()->withErrors(['phone' => 'Could not send: ' . mb_substr($body, 0, 160)]);
    }
}
