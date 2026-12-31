<?php

namespace App\Http\Controllers\Super;

use App\Http\Controllers\Controller;
use App\Models\BillingGateway;
use App\Models\BillingMethod;
use App\Models\Plan;
use App\Models\SubscriptionPayment;
use App\Services\Gateways\GatewayConfig;
use App\Services\SubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

/** Client der subscription payment: approve, number ar merchant gateway */
class PaymentController extends Controller
{
    private const PER_PAGE = 20;
    private const TABS = ['pending', 'approved', 'rejected', 'all'];

    public function index(Request $request)
    {
        SubscriptionService::recheckLater();
        $f = [
            'status' => in_array($request->query('status'), self::TABS, true) ? $request->query('status') : 'pending',
            'search' => mb_substr(trim((string) $request->query('search', '')), 0, 60),
        ];
        $like = addcslashes($f['search'], '%_\\') . '%';
        $plans = Plan::cached();

        return Inertia::render('Super/Payments', [
            'filters' => $f,
            'payments' => SubscriptionPayment::with('tenant:id,name,owner_phone,expires_at,status')
                // shesh na kora gateway payment shudhu "All" e
                ->when($f['status'] !== 'all', fn ($q) => $q->where('status', $f['status']))
                ->when($f['search'] !== '', fn ($q) => $q->where(fn ($w) => $w->where('trx_id', 'like', $like)
                    ->orWhereHas('tenant', fn ($t) => $t->where('name', 'like', $like))))
                ->orderByDesc('id')->paginate(self::PER_PAGE)->withQueryString()
                ->through(fn ($p) => $p->only(['id', 'months', 'amount', 'method', 'status', 'trx_id', 'sender', 'note', 'decided_by']) + [
                    'online' => (bool) $p->gateway,
                    'client' => $p->tenant?->name ?? '',
                    'phone' => $p->tenant?->owner_phone,
                    'ends' => $p->tenant?->expires_at?->format('d M Y'),
                    'plan' => $plans[$p->plan_id]['name'] ?? '',
                    'date' => $p->created_at->format('d M Y, g:i A'),
                    'decided' => $p->decided_at?->format('d M Y, g:i A'),
                ]),
        ]);
    }

    public function approve(Request $request, SubscriptionPayment $payment)
    {
        $data = $request->validate([
            'months' => ['required', 'integer', 'min:1', 'max:60'],
            'amount' => ['required', 'numeric', 'min:0', 'max:10000000'],
        ]);
        abort_if($payment->gateway !== null, 422, 'Online payments confirm by themselves.');
        if (! SubscriptionService::approve($payment, Auth::guard('super')->user()->name, null, (int) $data['months'], (float) $data['amount'])) {
            return back()->with('error', 'This payment was already handled.');
        }
        $t = $payment->tenant()->first();

        return back()->with('success', $t->name . ' approved.' . ($t->expires_at ? ' Valid until ' . $t->expires_at->format('d M Y') . '.' : '')
            . ($t->isBlocked() ? ' It is still blocked for another reason.' : ''));
    }

    public function reject(Request $request, SubscriptionPayment $payment)
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:200']], ['note.required' => 'Write a reason. The client will see it.']);
        // trx_key khali: client vul thik kore abar pathate pare
        $done = SubscriptionPayment::whereKey($payment->id)->whereNull('gateway')->where('status', 'pending')->update([
            'status' => 'rejected', 'trx_key' => null, 'note' => $data['note'], 'decided_by' => Auth::guard('super')->user()->name, 'decided_at' => now(),
        ]);

        return $done ? back()->with('success', 'Payment rejected.') : back()->with('error', 'This payment was already handled.');
    }

    // ---------- number ar merchant ----------

    public function methods()
    {
        return Inertia::render('Super/PaymentMethods', [
            'methods' => BillingMethod::orderBy('id')->get(['id', 'name', 'number', 'type', 'instructions', 'is_active']),
            'gateways' => GatewayConfig::summary(BillingGateway::all()),
        ]);
    }

    private function methodData(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:40'],
            'number' => ['required', 'string', 'max:60'],
            'type' => ['nullable', 'string', 'max:40'],
            'instructions' => ['nullable', 'string', 'max:500'],
            'is_active' => ['required', 'boolean'],
        ]);
    }

    public function storeMethod(Request $request)
    {
        BillingMethod::create($this->methodData($request));

        return back()->with('success', 'Payment number added.');
    }

    public function updateMethod(Request $request, BillingMethod $method)
    {
        $method->update($this->methodData($request));

        return back()->with('success', 'Payment number saved.');
    }

    public function destroyMethod(BillingMethod $method)
    {
        $method->delete();

        return back()->with('success', 'Payment number deleted.');
    }

    public function gateway(Request $request, string $gateway)
    {
        GatewayConfig::save($request, $gateway, BillingGateway::firstOrNew(['gateway' => $gateway]));

        return back()->with('success', ($gateway === 'bkash' ? 'bKash' : 'Nagad') . ' merchant saved.');
    }
}
