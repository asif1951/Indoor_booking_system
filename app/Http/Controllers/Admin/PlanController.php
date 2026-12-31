<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BillingMethod;
use App\Models\Plan;
use App\Models\SubscriptionPayment;
use App\Models\Tenant;
use App\Models\TenantPayment;
use App\Services\SubscriptionService;
use App\Support\Features;
use App\Support\Tenancy;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Client er nijer subscription: plan, koto din baki, taka dewa */
class PlanController extends Controller
{
    private const MAX_WAITING = 3;

    /** Cache kora row te shob column nei, tai puro row */
    private function client(): Tenant
    {
        abort_if(Tenancy::id() === Tenancy::DEFAULT_ID, 404);

        return Tenant::findOrFail(Tenancy::id());
    }

    public function index(Request $request)
    {
        $t = $this->client();
        $plan = Plan::findOrFail($t->plan_id);
        SubscriptionService::recheckLater((int) $t->id);
        $names = Plan::cached();

        return Inertia::render('Admin/Plan/Index', [
            'plan' => [
                'name' => $plan->name,
                'description' => $plan->description,
                'features' => array_values(array_map(fn ($k) => Features::ALL[$k][0], array_intersect(array_keys(Features::ALL), $t->planInfo()['features']))),
                'max_grounds' => $plan->max_grounds,
            ],
            'state' => [
                'until' => $t->expires_at?->format('d M Y'),
                'days' => $t->daysLeft(),
                'ended' => ! $t->isLive(),
                'message' => $t->isBlocked() ? $t->block_message : null,
            ],
            'discount' => $t->discount_type ? ['type' => $t->discount_type, 'value' => $t->discount_value] : null,
            'options' => array_map(function ($m) use ($t, $plan) {
                $from = $t->expires_at && $t->expires_at->isFuture() ? $t->expires_at : today();

                return ['months' => $m, 'until' => $from->copy()->addMonthsNoOverflow($m)->format('d M Y')] + SubscriptionService::price($t, $plan, $m);
            }, range(1, SubscriptionService::MAX_MONTHS)),
            'methods' => BillingMethod::where('is_active', true)->orderBy('id')->get(['id', 'name', 'number', 'type', 'instructions'])
                ->map(fn ($m) => $m->toArray() + ['action' => $m->action()]),
            'gateways' => SubscriptionService::gateways((bool) $request->attributes->get('tenant_viewing')),
            'requests' => SubscriptionPayment::where('tenant_id', $t->id)->whereIn('status', ['pending', 'rejected'])->orderByDesc('id')->limit(5)->get()
                ->map(fn ($p) => $p->only(['id', 'status', 'months', 'amount', 'method', 'trx_id', 'note']) + ['date' => $p->created_at->format('d M Y')]),
            'payments' => TenantPayment::where('tenant_id', $t->id)->orderByDesc('id')->paginate(10)->withQueryString()->through(fn ($p) => [
                'id' => $p->id, 'date' => $p->created_at->format('d M Y'), 'plan' => $names[$p->plan_id]['name'] ?? '', 'months' => $p->months,
                'amount' => $p->amount, 'method' => $p->method, 'until' => $p->expires_at?->format('d M Y'),
            ]),
        ]);
    }

    /** @return array{0: Tenant, 1: Plan, 2: int, 3: float} dam shob somoy server theke */
    private function order(Request $request): array
    {
        $months = (int) $request->validate(['months' => ['required', 'integer', 'between:1,' . SubscriptionService::MAX_MONTHS]])['months'];
        $t = $this->client();
        $plan = Plan::findOrFail($t->plan_id);
        $amount = SubscriptionService::price($t, $plan, $months)['amount'];
        if (! $t->expires_at || $amount <= 0) {
            throw ValidationException::withMessages(['months' => 'Your plan has nothing to pay right now.']);
        }

        return [$t, $plan, $months, $amount];
    }

    /** Hate taka pathiye Transaction ID dewa: super admin approve korbe */
    public function pay(Request $request)
    {
        [$t, $plan, $months, $amount] = $this->order($request);
        $data = $request->validate([
            'method_id' => ['required', 'integer', Rule::exists('billing_methods', 'id')->where('is_active', true)],
            'trx_id' => ['required', 'string', 'min:4', 'max:64', 'regex:/^[A-Za-z0-9\-\/ ]+$/'],
            'sender' => ['nullable', 'string', 'max:30'],
        ], ['trx_id.regex' => 'Use only letters and numbers.', 'method_id.required' => 'Choose where you sent the money.']);

        if (SubscriptionPayment::where('tenant_id', $t->id)->where('status', 'pending')->count() >= self::MAX_WAITING) {
            throw ValidationException::withMessages(['trx_id' => 'You already have payments waiting for approval. Please wait for them first.']);
        }
        $trx = SubscriptionPayment::trxKey($data['trx_id']);
        try {
            SubscriptionPayment::create(SubscriptionService::ids() + [
                'tenant_id' => $t->id, 'plan_id' => $plan->id, 'months' => $months, 'amount' => $amount,
                'method' => BillingMethod::findOrFail($data['method_id'])->name, 'status' => 'pending',
                'trx_id' => $trx, 'trx_key' => $trx, 'sender' => $data['sender'] ?? null,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['trx_id' => 'This Transaction ID was already sent.']);
        }

        return back()->with('success', 'Payment sent. We will check it and extend your plan.');
    }

    /** bKash / Nagad er page e pathay */
    public function online(Request $request)
    {
        [$t, $plan, $months, $amount] = $this->order($request);
        $gateway = (string) $request->input('gateway');
        if (! in_array($gateway, SubscriptionService::gateways((bool) $request->attributes->get('tenant_viewing')), true)) {
            throw ValidationException::withMessages(['gateway' => 'This payment is not available now.']);
        }
        try {
            $url = SubscriptionService::start($t, $plan, $gateway, $months, $amount);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['gateway' => 'Could not open the payment page. Please try again.']);
        }

        return Inertia::location($url);
    }

    /** Gateway theke fire ashe. Query te ja-i thakuk, server nije gateway ke jiggesh kore */
    public function callback(Request $request, string $gateway, string $token)
    {
        $payment = SubscriptionPayment::where('token', $token)->where('gateway', $gateway)->firstOrFail();
        $status = strtolower((string) $request->query('status'));
        $payment = SubscriptionService::settle($payment, $status === 'success', in_array($status, ['cancel', 'failure', 'aborted'], true));
        $tenant = $payment->tenant;

        return response()->view('billing-result', [
            'payment' => $payment,
            'until' => $tenant->expires_at?->format('d M Y'),
            // super admin "Open panel" theke test korle main site-ei fire jay
            'back' => (int) $request->session()->get('tenant_view') === (int) $tenant->id ? '/admin/plan' : $tenant->url() . '/admin/plan',
        ]);
    }
}
