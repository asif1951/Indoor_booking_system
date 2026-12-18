<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PushSubscription;
use App\Services\BookingPushService;
use Illuminate\Http\Request;

class PushController extends Controller
{
    /** Ei browser/phone ke notification pathanor jonno save kore. */
    public function subscribe(Request $request)
    {
        $data = $request->validate([
            'endpoint'    => ['required', 'url:https', 'max:2000'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth'   => ['required', 'string', 'max:255'],
        ]);

        PushSubscription::updateOrCreate(
            ['endpoint_hash' => PushSubscription::hashFor($data['endpoint'])],
            [
                'user_id'    => $request->user()->id,
                'endpoint'   => $data['endpoint'],
                'p256dh'     => $data['keys']['p256dh'],
                'auth'       => $data['keys']['auth'],
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
            ]
        );

        return response()->json(['ok' => true]);
    }

    public function unsubscribe(Request $request)
    {
        $data = $request->validate(['endpoint' => ['required', 'url:https', 'max:2000']]);

        PushSubscription::where('endpoint_hash', PushSubscription::hashFor($data['endpoint']))->delete();

        return response()->json(['ok' => true]);
    }

    /** "Send test" — nijer device e ekta test notification. */
    public function test(Request $request, BookingPushService $push)
    {
        $subs = PushSubscription::where('user_id', $request->user()->id)->get();

        $sent = $push->send($subs, [
            'title' => 'Test notification',
            'body'  => 'Booking alerts are working on this device.',
            'url'   => '/admin/bookings',
            'tag'   => 'booking-test',
            'badge' => BookingPushService::pendingCount(),
        ]);

        return response()->json(['ok' => $sent > 0, 'sent' => $sent]);
    }
}
