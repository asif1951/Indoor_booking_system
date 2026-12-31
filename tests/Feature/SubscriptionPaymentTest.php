<?php

namespace Tests\Feature;

use App\Models\BillingGateway;
use App\Models\BillingMethod;
use App\Models\Plan;
use App\Models\SubscriptionPayment;
use App\Models\SuperAdmin;
use App\Models\Tenant;
use App\Models\TenantPayment;
use App\Models\User;
use App\Services\SubscriptionService;
use App\Services\TenantProvisioner;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SubscriptionPaymentTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $t;
    private BillingMethod $number;
    private string $gatewayStatus = 'Completed';

    protected function setUp(): void
    {
        parent::setUp();
        $this->t = $this->make('alpha');
        $this->number = BillingMethod::create(['name' => 'bKash', 'number' => '01700000000', 'type' => 'Personal', 'is_active' => true]);
        Http::preventStrayRequests();
        Http::fake(function ($r) {
            $url = $r->url();
            if (str_ends_with($url, '/auth/grant-token')) {
                return Http::response(['id_token' => 'tok']);
            }
            if (str_ends_with($url, '/payment/create')) {
                return Http::response(['paymentId' => 'P' . $r['merchantInvoiceNumber'], 'bkashURL' => 'https://pay.example/x']);
            }
            $p = SubscriptionPayment::where('gateway_ref', $r['paymentId'])->firstOrFail();

            return Http::response(['transactionStatus' => $this->gatewayStatus, 'trxId' => 'AUTO' . $p->id, 'amount' => $p->amount, 'merchantInvoiceNumber' => $p->order_id]);
        });
    }

    private function make(string $slug): Tenant
    {
        $t = TenantProvisioner::create(['name' => ucfirst($slug), 'slug' => $slug, 'domain' => null, 'plan_id' => 1, 'owner_name' => 'O',
            'owner_email' => 'o@example.com', 'owner_phone' => '01711111111'], 'Password123');
        $t->update(['expires_at' => now()->addDays(20)->toDateString()]);

        return $t->fresh();
    }

    private function asOwner(?Tenant $t = null, string $role = 'admin'): static
    {
        $t ??= $this->t;
        Auth::forgetGuards();
        $user = Tenancy::run($t, fn () => User::where('role', $role)->first() ?? User::factory()->create(['role' => $role]));

        return $this->actingAs($user, 'web');
    }

    private function asSuper(): static
    {
        return $this->actingAs(SuperAdmin::firstOrCreate(['email' => 's@example.com'], ['name' => 'Boss', 'password' => 'Password123']), 'super');
    }

    private function url(string $path, string $slug = 'alpha'): string
    {
        return "http://{$slug}.localhost{$path}";
    }

    private function send(array $more = [])
    {
        return $this->asOwner()->post($this->url('/admin/plan/pay'), $more + ['months' => 1, 'method_id' => $this->number->id, 'trx_id' => 'abc 12345']);
    }

    private function gateway(bool $sandbox = false): void
    {
        BillingGateway::create(['gateway' => 'bkash', 'enabled' => true, 'sandbox' => $sandbox, 'credentials' => ['app_key' => 'k', 'app_secret' => 's', 'username' => 'u', 'password' => 'p']]);
    }

    private function online(): SubscriptionPayment
    {
        $this->asOwner()->withHeaders(['X-Inertia' => 'true'])->post($this->url('/admin/plan/online'), ['months' => 1, 'gateway' => 'bkash'])
            ->assertStatus(409)->assertHeader('X-Inertia-Location', 'https://pay.example/x');
        $this->flushHeaders();

        return SubscriptionPayment::latest('id')->firstOrFail();
    }

    private function back(SubscriptionPayment $p, string $status = 'success')
    {
        return $this->get("http://localhost/billing/bkash/callback/{$p->token}?status={$status}");
    }

    public function test_client_sends_trx_and_super_admin_approval_extends_the_date(): void
    {
        $this->t->update(['discount_type' => 'percent', 'discount_value' => 20]);
        $price = Plan::find(1)->price_monthly * 0.8;
        // browser theke pathano dam dhora hoy na
        $this->send(['amount' => 1])->assertSessionHasNoErrors()->assertSessionHas('success');
        $p = SubscriptionPayment::firstOrFail();
        $this->assertSame(['pending', (float) $price, 'bKash'], [$p->status, $p->amount, $p->method]);
        $this->assertSame(now()->addDays(20)->toDateString(), $this->t->fresh()->expires_at->toDateString());

        // ek-i ID duibar na, onno client o na
        $this->send(['trx_id' => 'ABC12345'])->assertSessionHasErrors('trx_id');
        $b = $this->make('beta');
        $this->asOwner($b)->post($this->url('/admin/plan/pay', 'beta'), ['months' => 1, 'method_id' => $this->number->id, 'trx_id' => 'Abc12345'])->assertSessionHasErrors('trx_id');

        $this->asSuper()->get('http://localhost/super-admin/payments')->assertInertia(fn ($i) => $i->where('payments.total', 1)->where('payments.data.0.client', 'Alpha')->where('waitingPayments', 1));
        $this->post("http://localhost/super-admin/payments/{$p->id}/approve", ['months' => 1, 'amount' => $price])->assertSessionHas('success');
        $until = now()->addDays(20)->startOfDay()->addMonthsNoOverflow(1)->toDateString();
        $this->assertSame($until, $this->t->fresh()->expires_at->toDateString());
        $this->assertSame([1, (float) $price], [TenantPayment::count(), TenantPayment::first()->amount]);

        // duibar approve / pore reject: kichu bodlay na
        $this->post("http://localhost/super-admin/payments/{$p->id}/approve", ['months' => 1, 'amount' => $price])->assertSessionHas('error');
        $this->post("http://localhost/super-admin/payments/{$p->id}/reject", ['note' => 'x'])->assertSessionHas('error');
        $this->assertSame($until, $this->t->fresh()->expires_at->toDateString());
        $this->assertSame(1, TenantPayment::count());
    }

    public function test_client_can_pay_for_any_number_of_months(): void
    {
        BillingMethod::create(['name' => 'Nagad', 'number' => '01800000000', 'type' => 'merchant', 'is_active' => true]);
        BillingMethod::create(['name' => 'Rocket', 'number' => '01900000000', 'is_active' => true]);
        $plan = Plan::find(1);
        $this->asOwner()->get($this->url('/admin/plan'))->assertInertia(fn ($i) => $i
            ->has('options', 60)->where('options.4.months', 5)->where('options.4.amount', fn ($v) => (float) $v === $plan->price_monthly * 5.0)
            ->where('options.4.until', now()->addDays(20)->startOfDay()->addMonthsNoOverflow(5)->format('d M Y'))
            ->where('methods.0.action', 'Send Money')->where('methods.1.action', 'Payment')->where('methods.2.action', null));

        foreach ([0, 61, 2.5, 'x'] as $bad) {
            $this->send(['months' => $bad])->assertSessionHasErrors('months');
        }
        $this->send(['months' => 5])->assertSessionHasNoErrors();
        $p = SubscriptionPayment::firstOrFail();
        $this->assertSame([5, $plan->price_monthly * 5.0], [$p->months, $p->amount]);
        SubscriptionService::approve($p, 'Boss');
        $this->assertSame(now()->addDays(20)->startOfDay()->addMonthsNoOverflow(5)->toDateString(), $this->t->fresh()->expires_at->toDateString());
    }

    public function test_rejected_payment_shows_reason_and_can_be_sent_again(): void
    {
        $this->send();
        $p = SubscriptionPayment::firstOrFail();
        $this->asSuper()->post("http://localhost/super-admin/payments/{$p->id}/reject", ['note' => ''])->assertSessionHasErrors('note');
        $this->post("http://localhost/super-admin/payments/{$p->id}/reject", ['note' => 'Not found'])->assertSessionHas('success');
        $this->assertSame(0, TenantPayment::count());
        $this->asOwner()->get($this->url('/admin/plan'))->assertInertia(fn ($i) => $i->where('requests.0.status', 'rejected')->where('requests.0.note', 'Not found'));
        $this->send()->assertSessionHasNoErrors();
        $this->asSuper()->get('http://localhost/super-admin/payments?status=rejected')->assertInertia(fn ($i) => $i->where('payments.total', 1));
        $this->get('http://localhost/super-admin/payments?search=abc')->assertInertia(fn ($i) => $i->where('payments.total', 1));
        $this->get('http://localhost/super-admin/payments?status=all&search=zzz')->assertInertia(fn ($i) => $i->where('payments.total', 0));
    }

    public function test_ended_client_can_log_in_only_to_pay_and_site_returns_after_approval(): void
    {
        $this->t->update(['expires_at' => now()->subDays(3)->toDateString()]);
        $this->get($this->url('/'))->assertStatus(503);
        $login = '/' . config('app.admin_login_path');
        $this->get($this->url($login))->assertOk()->assertInertia(fn ($i) => $i->component('Auth/Login')->where('status', 'Your subscription has ended. Log in to renew it.'));
        $this->post($this->url($login), ['email' => 'o@example.com', 'password' => 'Password123'])->assertRedirect();
        $this->assertAuthenticated('web');

        foreach (['/dashboard', '/admin/bookings', '/admin/settings'] as $path) {
            $this->asOwner()->get($this->url($path))->assertRedirect($this->url('/admin/plan'));
        }
        $this->post($this->url('/admin/slots'), [])->assertStatus(303);
        $this->getJson($this->url('/admin/bookings/pending-count'))->assertStatus(503);
        $this->get($this->url('/admin/plan'))->assertOk()->assertInertia(fn ($i) => $i->where('state.ended', true)->where('subscription.ended', true)->has('methods', 1));
        $this->send()->assertSessionHasNoErrors();

        $p = SubscriptionPayment::firstOrFail();
        $this->asSuper()->post("http://localhost/super-admin/payments/{$p->id}/approve", ['months' => 1, 'amount' => 5])->assertSessionHas('success');
        $this->assertSame(now()->startOfDay()->addMonthsNoOverflow(1)->toDateString(), $this->t->fresh()->expires_at->toDateString());
        $this->get($this->url('/'))->assertOk();
    }

    public function test_blocked_for_payment_can_pay_but_other_blocks_cannot(): void
    {
        $this->t->block('payment', 'Please pay', null, 'Boss');
        $this->asOwner()->get($this->url('/admin/plan'))->assertOk()->assertInertia(fn ($i) => $i->where('state.message', 'Please pay'));
        $this->send();
        $p = SubscriptionPayment::firstOrFail();
        $this->t->fresh()->unblock('Boss');
        $this->t->fresh()->block('terms', 'Call us', null, 'Boss');
        $this->asOwner()->get($this->url('/admin/plan'))->assertStatus(503);
        SubscriptionService::approve($p, 'Boss');
        $this->assertTrue($this->t->fresh()->isBlocked());
    }

    public function test_gateway_payment_confirms_and_renews_by_itself_once(): void
    {
        $this->gateway();
        $this->asOwner()->get($this->url('/admin/plan'))->assertInertia(fn ($i) => $i->where('gateways', ['bkash']));
        $p = $this->online();
        $until = now()->addDays(20)->startOfDay()->addMonthsNoOverflow(1);
        $this->back($p)->assertOk()->assertSee('Payment received')->assertSee($until->format('d M Y'));
        $this->back($p)->assertOk();
        $this->assertSame($until->toDateString(), $this->t->fresh()->expires_at->toDateString());
        $this->assertSame([1, 'approved', 'AUTO' . $p->id], [TenantPayment::count(), $p->fresh()->status, $p->fresh()->trx_id]);

        // ek-i ID hate dile neowa hoy na; online payment super admin hate approve korte pare na
        $this->send(['trx_id' => 'auto' . $p->id])->assertSessionHasErrors('trx_id');
        $this->asSuper()->post("http://localhost/super-admin/payments/{$p->id}/approve", ['months' => 9, 'amount' => 1])->assertStatus(422);
    }

    public function test_fake_success_cancel_and_closed_browser(): void
    {
        $this->gateway();
        $old = $this->t->expires_at->toDateString();
        $this->gatewayStatus = 'Initiated';
        $p = $this->online();
        $this->back($p)->assertSee('Checking your payment');
        $this->back($p, 'cancel')->assertSee('Payment not completed');
        $this->assertSame($old, $this->t->fresh()->expires_at->toDateString());

        // taka diye browser bondho: pore My Plan khullei confirm
        $q = $this->online();
        $this->gatewayStatus = 'Completed';
        DB::table('subscription_payments')->where('id', $q->id)->update(['created_at' => now()->subMinutes(5)]);
        $this->asOwner()->get($this->url('/admin/plan'))->assertOk();
        $this->app->terminate();
        $this->assertSame('approved', $q->fresh()->status);
        $this->assertSame(1, TenantPayment::count());
    }

    public function test_same_money_is_not_counted_twice_between_hand_and_gateway(): void
    {
        $this->gateway();
        $p = $this->online();
        $this->send(['trx_id' => 'AUTO' . $p->id])->assertSessionHasNoErrors();
        $hand = SubscriptionPayment::latest('id')->first();
        SubscriptionService::approve($hand, 'Boss');
        $this->back($p)->assertOk();
        $this->assertSame(1, TenantPayment::count());

        $q = $this->online();
        $this->send(['trx_id' => 'AUTO' . $q->id])->assertSessionHasNoErrors();
        $this->back($q)->assertSee('Payment received');
        $this->assertSame(2, TenantPayment::count());
        $this->assertSame('rejected', SubscriptionPayment::latest('id')->first()->status);
    }

    public function test_test_mode_is_hidden_from_clients(): void
    {
        $this->gateway(true);
        $this->asOwner()->get($this->url('/admin/plan'))->assertInertia(fn ($i) => $i->where('gateways', []));
        $this->post($this->url('/admin/plan/online'), ['months' => 1, 'gateway' => 'bkash'])->assertSessionHasErrors('gateway');
    }

    public function test_reminder_starts_seven_days_before_and_only_for_the_owner(): void
    {
        $notice = fn (int $days, string $role = 'admin') => tap(null, fn () => $this->t->update(['expires_at' => now()->addDays($days)->toDateString()]))
            ?? $this->asOwner(null, $role)->get($this->url('/admin/bookings'))->viewData('page')['props']['subscription'];
        $this->assertFalse($notice(8)['remind']);
        $this->assertSame([true, 7, false], [$notice(7)['remind'], $notice(7)['days'], $notice(7)['ended']]);
        $this->assertSame([true, 0], [$notice(0)['remind'], $notice(0)['days']]);
        $this->assertNull($notice(3, 'manager'));
        $this->asOwner(null, 'manager')->get($this->url('/admin/plan'))->assertStatus(403);
    }

    public function test_main_site_and_open_ended_clients_have_nothing_to_pay(): void
    {
        Auth::forgetGuards();
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get('http://localhost/admin/plan')->assertNotFound();
        $this->t->update(['expires_at' => null]);
        $this->send()->assertSessionHasErrors('months');
    }

    public function test_super_admin_manages_numbers_and_merchant_keys_stay_secret(): void
    {
        $this->get('http://localhost/super-admin/payments/methods')->assertRedirect();
        $this->asSuper()->post('http://localhost/super-admin/payments/methods', ['name' => 'Nagad', 'number' => '', 'is_active' => true])->assertSessionHasErrors('number');
        $this->post('http://localhost/super-admin/payments/methods', ['name' => 'Nagad', 'number' => '018', 'is_active' => false])->assertSessionHasNoErrors();
        $hidden = BillingMethod::latest('id')->first();
        $this->put('http://localhost/super-admin/payments/gateways/bkash', ['enabled' => true, 'sandbox' => true, 'app_key' => 'KEY1', 'app_secret' => 'TOPSECRET', 'username' => 'u', 'password' => 'PASSW'])->assertSessionHasNoErrors();
        $this->get('http://localhost/super-admin/payments/methods')->assertOk()->assertDontSee('TOPSECRET')->assertDontSee('PASSW')->assertInertia(fn ($i) => $i->where('gateways.bkash.enabled', true)->has('methods', 2));
        $this->assertStringNotContainsString('TOPSECRET', DB::table('billing_gateways')->value('credentials'));
        $this->send(['method_id' => $hidden->id])->assertSessionHasErrors('method_id');
        $this->asSuper()->delete("http://localhost/super-admin/payments/methods/{$hidden->id}")->assertSessionHas('success');
    }
}
