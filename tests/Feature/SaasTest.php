<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Customer;
use App\Models\Ground;
use App\Models\Plan;
use App\Models\RecurringSlot;
use App\Models\Setting;
use App\Models\SuperAdmin;
use App\Models\Tenant;
use App\Models\TenantPayment;
use App\Models\User;
use App\Services\TenantProvisioner;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class SaasTest extends TestCase
{
    use RefreshDatabase;

    private function client(string $slug, int $plan = 2, array $more = []): Tenant
    {
        return TenantProvisioner::create($more + [
            'name' => ucfirst($slug) . ' Turf', 'slug' => $slug, 'domain' => $slug . '-turf.com', 'plan_id' => $plan,
            'owner_name' => 'Owner', 'owner_email' => 'owner@example.com', 'owner_phone' => '01711111111',
        ], 'Password123');
    }

    private function owner(Tenant $t): User
    {
        return Tenancy::run($t, fn () => User::firstOrFail());
    }

    private function super(): SuperAdmin
    {
        return SuperAdmin::create(['name' => 'S', 'email' => 's@example.com', 'password' => 'Password123']);
    }

    private function booking(Tenant $t, string $phone = '01811111111'): Booking
    {
        return Tenancy::run($t, function () use ($phone) {
            $g = Ground::firstOrFail();
            $slot = RecurringSlot::create(['ground_id' => $g->id, 'start_time' => '17:00:00', 'end_time' => '18:00:00', 'price' => 1000, 'is_active' => true]);

            return Booking::create([
                'ground_id' => $g->id, 'customer_name' => 'Karim', 'customer_phone' => $phone, 'recurring_slot_id' => $slot->id,
                'booking_date' => now()->addDay()->toDateString(), 'price' => 1000, 'paid_amount' => 500, 'booking_code' => 'BK-' . strtoupper(\Str::random(10)),
                'status' => 'confirmed', 'payment_method' => 'bkash', 'transaction_id' => 'TRX123456',
            ]);
        });
    }

    public function test_each_domain_shows_its_own_client(): void
    {
        $this->client('alpha');
        $this->client('beta', 2, ['domain' => null]);

        $this->get('http://alpha-turf.com/')->assertOk()->assertSee('Alpha Turf')->assertDontSee('Beta Turf');
        $this->get('http://www.alpha-turf.com/contact')->assertOk()->assertSee('Alpha Turf');
        $this->get('http://beta.localhost/')->assertOk()->assertSee('Beta Turf');
        $this->get('http://unknown.com/')->assertNotFound();
        $this->get('http://nobody.localhost/')->assertNotFound();
    }

    public function test_clients_cannot_see_or_change_each_others_data(): void
    {
        $a = $this->client('alpha');
        $b = $this->client('beta');
        $bb = $this->booking($b);
        $bg = Tenancy::run($b, fn () => Ground::first());

        $this->actingAs($this->owner($a));
        $url = 'http://alpha-turf.com';
        $this->get($url . '/admin/bookings')->assertOk()->assertDontSee('Karim');
        $this->get($url . '/admin/customers')->assertOk()->assertDontSee('01811111111');
        $this->get($url . '/voucher/' . $bb->booking_code)->assertNotFound();
        $this->patch($url . "/admin/bookings/{$bb->id}/status", ['status' => 'cancelled'])->assertNotFound();
        $this->put($url . "/admin/grounds/{$bg->id}", ['name' => 'Hacked'])->assertNotFound();
        $this->post($url . '/admin/closed-dates', ['ground_id' => $bg->id, 'from' => now()->toDateString(), 'to' => now()->toDateString()])->assertSessionHasErrors('ground_id');
        $this->assertSame('confirmed', Tenancy::run($b, fn () => $bb->fresh()->status));

        // customer list o alada
        $this->assertSame(0, Tenancy::run($a, fn () => Customer::count()));
        $this->assertSame(1, Tenancy::run($b, fn () => Customer::count()));
    }

    public function test_login_of_one_client_does_not_work_on_another(): void
    {
        $a = $this->client('alpha', 2, ['owner_email' => 'a@example.com']);
        $this->client('beta', 2, ['owner_email' => 'b@example.com']);
        $login = '/' . config('app.admin_login_path');

        $this->post('http://beta-turf.com' . $login, ['email' => 'a@example.com', 'password' => 'Password123'])->assertSessionHasErrors('email');
        $this->assertFalse(Auth::guard('web')->check());

        // alpha er session cookie beta te cholbe na
        $key = Auth::guard('web')->getName();
        $this->app['auth']->forgetGuards();
        $this->withSession([$key => $this->owner($a)->id])->get('http://beta-turf.com/admin/bookings')->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->withSession([$key => $this->owner($a)->id])->get('http://alpha-turf.com/admin/bookings')->assertOk();
    }

    public function test_client_sets_own_name_without_touching_others(): void
    {
        $a = $this->client('alpha');
        $b = $this->client('beta');
        $this->actingAs($this->owner($a))->post('http://alpha-turf.com/admin/settings', ['site_name' => 'My New Name', 'hero_title' => 'Play At', 'theme_color' => 'green', 'advance_mode' => 'percent', 'advance_value' => 50])->assertSessionHasNoErrors();

        $this->get('http://alpha-turf.com/')->assertOk()->assertSee(\App\Support\Theme::css('green'), false)->assertSee('Play At');
        $this->get('http://beta-turf.com/')->assertOk()->assertSee(\App\Support\Theme::css(), false)->assertDontSee('Play At');
        $this->assertSame('My New Name', Tenancy::run($a, fn () => Setting::allCached()['site_name']));
        $this->assertSame('Beta Turf', Tenancy::run($b, fn () => Setting::allCached()['site_name']));
        Tenancy::set(Tenant::find(1));
        $this->assertNotSame('My New Name', Setting::where('key', 'site_name')->value('value'));
    }

    public function test_plan_decides_features_and_limits_at_once(): void
    {
        $a = $this->client('alpha', 1);
        $this->actingAs($this->owner($a));
        $url = 'http://alpha-turf.com';

        foreach (['shop', 'income', 'expenses', 'reports', 'offers', 'staff', 'sms', 'customers'] as $x) {
            $this->get("{$url}/admin/{$x}")->assertForbidden();
        }
        $this->get($url . '/admin/dues')->assertOk();
        $this->post($url . '/admin/grounds', ['name' => 'Two', 'location' => 'X', 'players' => '5 v 5'])->assertSessionHasErrors('name');

        // super admin Basic e shop dilo, dues nilo: sathe sathe kaj korbe
        Plan::find(1)->update(['features' => ['shop'], 'max_grounds' => 2]);
        $this->get($url . '/admin/shop')->assertOk();
        $this->get($url . '/admin/dues')->assertForbidden();
        $this->get($url . '/gallery')->assertNotFound();
        $this->post($url . '/admin/grounds', ['name' => 'Two', 'location' => 'X', 'players' => '5 v 5'])->assertSessionHasNoErrors();
    }

    public function test_expired_or_turned_off_client_stops(): void
    {
        $a = $this->client('alpha', 2, ['expires_at' => now()->subDay()->toDateString()]);
        $this->get('http://alpha-turf.com/')->assertStatus(503)->assertSee('not available');
        $a->update(['expires_at' => now()->toDateString()]);
        $this->get('http://alpha-turf.com/')->assertOk();
        $a->update(['status' => 'suspended']);
        $this->get('http://alpha-turf.com/')->assertStatus(503);
        $this->get('http://localhost/')->assertOk();
    }

    public function test_super_panel_is_closed_to_clients_and_guests(): void
    {
        $a = $this->client('alpha');
        $this->get('/super-admin')->assertRedirect(route('super.login'));
        $this->get('http://alpha-turf.com/super-admin/login')->assertNotFound();
        $this->actingAs($this->owner($a))->get('http://alpha-turf.com/super-admin/clients')->assertNotFound();
        $this->actingAs(Tenancy::run(Tenant::find(1), fn () => User::factory()->create(['role' => 'admin'])))->get('http://localhost/super-admin/clients')->assertRedirect(route('super.login'));
        $this->get('http://localhost/admin/bookings')->assertOk()->assertDontSee('super-admin');
    }

    public function test_super_admin_adds_renews_and_opens_a_client(): void
    {
        $this->actingAs($this->super(), 'super');
        foreach (['', '/clients', '/plans', '/account'] as $p) {
            $this->get('/super-admin' . $p)->assertOk();
        }

        $this->post('/super-admin/clients', [
            'name' => 'Gamma Arena', 'domain' => 'https://www.Gamma-Arena.com/', 'plan_id' => 1, 'owner_name' => 'Rahim',
            'owner_email' => 'g@example.com', 'owner_phone' => '01911111111', 'password' => 'Password123',
        ])->assertSessionHasNoErrors();
        $t = Tenant::where('slug', 'gamma-arena')->firstOrFail();
        $this->assertSame('gamma-arena.com', $t->domain);
        $this->post('/super-admin/clients', ['name' => 'X', 'domain' => 'gamma-arena.com', 'plan_id' => 1, 'owner_name' => 'R', 'owner_email' => 'x@example.com', 'password' => 'Password123'])->assertSessionHasErrors('domain');

        $this->get('/super-admin/clients?search=gamma')->assertSee('Gamma Arena');
        $this->get('/super-admin/clients?status=suspended')->assertDontSee('Gamma Arena');

        $t->update(['expires_at' => now()->addDays(5)->toDateString()]);
        $this->post("/super-admin/clients/{$t->id}/renew", ['plan_id' => 2, 'months' => 1, 'amount' => 2500, 'method' => 'bKash'])->assertSessionHasNoErrors();
        $this->assertSame(now()->addDays(5)->addMonthsNoOverflow(1)->toDateString(), $t->fresh()->expires_at->toDateString());
        $this->assertSame(2500.0, TenantPayment::first()->amount);

        // panel khola + ferot
        $this->post("/super-admin/clients/{$t->id}/open")->assertRedirect('/dashboard');
        Auth::shouldUse('web');   // actingAs(super) default guard bodle dey, asol site e hoy na
        $this->get('/admin/grounds')->assertOk()->assertSee('Gamma Arena')->assertSee('Ground 1');
        $this->get('/leave-client-view')->assertRedirect(route('super.clients.index'));
        $this->get('/admin/grounds')->assertNotFound();

        $this->post('/super-admin/clients/1/block', ['reason' => 'terms'])->assertStatus(422);
    }

    public function test_sms_counts_per_client_and_in_total(): void
    {
        $a = $this->client('alpha');
        $b = $this->client('beta');
        foreach ([[$a, true], [$a, true], [$a, false], [$b, true]] as [$t, $ok]) {
            \App\Services\SmsStats::record($t->id, $ok);
        }
        $this->travel(1)->years();
        \App\Services\SmsStats::record($a->id, true);
        $this->travelBack();

        foreach (['day', 'week', 'month', 'year'] as $p) {
            $this->assertSame(['sent' => 2, 'failed' => 1], \App\Services\SmsStats::overview($a->id)[$p]);
            $this->assertSame(['sent' => 3, 'failed' => 1], \App\Services\SmsStats::overview(0)[$p]);
        }
        $this->assertCount(2, \App\Services\SmsStats::history($a->id, 'year'));

        $this->actingAs($this->owner($b))->get('http://beta-turf.com/admin/sms?period=year')->assertOk()
            ->assertInertia(fn ($i) => $i->where('overview.year.sent', 1)->where('period', 'year'));
        $this->actingAs($this->super(), 'super')->get('http://localhost/super-admin/sms?period=month')->assertOk()
            ->assertInertia(fn ($i) => $i->where('overview.month.sent', 3)->where('clients.data.0.name', 'Alpha Turf')->where('clients.data.0.sent', 2));
    }

    public function test_query_without_a_client_fails_instead_of_leaking(): void
    {
        Tenancy::set(null);
        $this->expectException(\RuntimeException::class);
        Booking::count();
    }
}
