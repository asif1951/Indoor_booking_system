<?php

namespace App\Http\Middleware;

use App\Services\SlotHoldService;
use Closure;
use Illuminate\Http\Request;

class EnsureSlotHold
{
    public function handle(Request $request, Closure $next)
    {
        $svc   = app(SlotHoldService::class);
        $token = (string) $request->input('hold_token', '');
        $date  = (string) $request->input('date', '');

        $ids = collect((array) $request->input('slot_ids', []))
            ->push($request->input('slot_id'))
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        // ❌ Onno keu ei slot hold kore rakhle booking block
        if ($date !== '' && $ids && $svc->isHeldByOther($date, $ids, $token)) {
            return back()->withErrors([
                'slot_id' => 'Someone else is booking this slot right now. Please pick another time.',
            ]);
        }

        $response = $next($request);

        // ✅ Booking successful hole hold release
        if ($token !== '' && $date !== '' && $request->hasSession()) {
            $errors = $request->session()->get('errors');
            if ($request->session()->has('success') && (! $errors || $errors->isEmpty())) {
                $svc->release($date, $token);
            }
        }

        return $response;
    }
}