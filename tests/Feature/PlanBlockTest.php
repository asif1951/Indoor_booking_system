<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\ShopSale;
use App\Models\SuperAdmin;
use App\Models\Tenant;
use App\Models\TenantBlock;
use App\Models\TenantPayment;
use App\Models\User;
use App\Services\TenantProvisioner;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PlanBlockTest extends TestCase
{
    use RefreshDatabase;

    private function client(int $plan = 2): Tenant
    {
        return TenantProvisioner::create([
            'name' => 'Alpha Turf', 'slug' => 'alpha', 'domain' => 'alpha-turf.com', 'plan_id' => $plan,
            'owner_name' => 'Owner', 'owner_email' => 'owner@example.com', 'owner_phone' => '01711111111',
        ], 'Password123');
    }

    private function asSuper(): void
    {
        $this->actingAs(SuperAdmin::create(['name' => 'Boss', 'email' => 's@example.com', 'password' => 'Password123']), 'super');
    }

    private function plan(array $more = []): array
    {
        return $more + ['name' => 'Gold', 'description' => 'Mid size', 'price_monthly' => 1500, 'price_yearly' => 15000, 'max_grounds' => 3, 'max_users' => null, 'features' => ['shop', 'dues']];
    }

    public function test_super_admin_makes_edits_and_deletes_plans(): void
    {
        $this->asSuper();
        $this->post('/super-admin/plans', $this->plan())->assertSessionHasNoErrors();
        $gold = Plan::where('name', 'Gold')->firstOrFail();
        $this->assertTrue($gold->is_active);
        $this->post('/super-admin/plans', $this->plan())->assertSessionHasErrors('name');
        $this->post('/super-admin/plans', $this->plan(['name' => 'Bad', 'features' => ['nope']]))->assertSessionHasErrors('features.0');

        // notun plan er feature sathe sathe client e lage
        $t = $this->client($gold->id);
        $this->assertSame(['shop', 'dues'], $t->planInfo()['features']);
        $this->put("/super-admin/plans/{$gold->id}", $this->plan(['features' => ['sms']]))->assertSessionHasNoErrors();
        $this->assertSame(['sms'], $t->planInfo()['features']);

        // client thakle muche na; payment history thakleo na
        $this->delete("/super-admin/plans/{$gold->id}")->assertSessionHas('error');
        $t->update(['plan_id' => 1]);
        $pay = TenantPayment::create(['tenant_id' => $t->id, 'plan_id' => $gold->id, 'amount' => 1, 'months' => 1]);
        $this->delete("/super-admin/plans/{$gold->id}")->assertSessionHas('error');
        $pay->delete();
        $this->delete("/super-admin/plans/{$gold->id}")->assertSessionHas('success');
        $this->assertNull(Plan::find($gold->id));
    }

    public function test_plan_list_filters_and_pages_in_backend(): void
    {
        $this->asSuper();
        foreach (range(1, 12) as $i) {
            Plan::create($this->plan(['name' => "Custom {$i}", 'is_active' => $i > 2]));
        }
        $this->get('/super-admin/plans')->assertInertia(fn ($p) => $p->where('plans.total', 14)->has('plans.data', 9));
        $this->get('/super-admin/plans?page=2')->assertInertia(fn ($p) => $p->has('plans.data', 5));
        $this->get('/super-admin/plans?status=off')->assertInertia(fn ($p) => $p->where('plans.total', 2));
        $this->get('/super-admin/plans?search=custom+12')->assertInertia(fn ($p) => $p->where('plans.total', 1)->where('plans.data.0.name', 'Custom 12'));
    }

    public function test_plan_that_is_off_cannot_be_given_but_stays_with_its_clients(): void
    {
        $this->asSuper();
        $t = $this->client(1);
        $this->patch('/super-admin/plans/1/toggle')->assertSessionHas('success');
        $new = ['name' => 'B', 'plan_id' => 1, 'owner_name' => 'R', 'owner_email' => 'x@example.com', 'password' => 'Password123'];
        $this->post('/super-admin/clients', $new)->assertSessionHasErrors('plan_id');
        $renew = ['months' => 1, 'amount' => 0];
        $this->post("/super-admin/clients/{$t->id}/renew", $renew + ['plan_id' => 1])->assertSessionHasNoErrors();
        $t->update(['plan_id' => 2]);
        $this->post("/super-admin/clients/{$t->id}/renew", $renew + ['plan_id' => 1])->assertSessionHasErrors('plan_id');
    }

    public function test_block_shows_message_to_owner_only_and_keeps_history(): void
    {
        $this->asSuper();
        $t = $this->client();
        $url = "http://localhost/super-admin/clients/{$t->id}";
        $this->get('http://alpha-turf.com/')->assertOk();

        $this->post($url . '/block', ['reason' => 'wrong'])->assertSessionHasErrors('reason');
        $this->post($url . '/block', ['reason' => 'terms', 'message' => 'Call us please', 'note' => 'secret note'])->assertSessionHasNoErrors();
        $this->post($url . '/block', ['reason' => 'terms'])->assertSessionHasErrors('reason');

        // customer karon dekhe na, client dekhe
        $this->get('http://alpha-turf.com/')->assertStatus(503)->assertSee('not available')->assertDontSee('Call us please')->assertDontSee('blocked');
        $this->get('http://alpha-turf.com/' . config('app.admin_login_path'))->assertStatus(503)->assertSee('Call us please')->assertDontSee('secret note');
        $this->actingAs(Tenancy::run($t, fn () => User::first()), 'web')->get('http://alpha-turf.com/admin/bookings')->assertStatus(503)->assertSee('Call us please');
        $this->get('http://alpha-turf.com/pay/bkash/callback/none')->assertNotFound(); // block page na, asol route

        $this->get('http://localhost/super-admin/clients?status=suspended')->assertInertia(fn ($p) => $p->where('clients.total', 1)->where('clients.data.0.block.reason', 'Terms violation'));

        // onno karon e block: renew korleo block thake
        $this->post($url . '/renew', ['plan_id' => 2, 'months' => 1, 'amount' => 10])->assertSessionHasNoErrors();
        $this->assertTrue($t->fresh()->isBlocked());

        $this->post($url . '/unblock')->assertSessionHas('success');
        $this->get('http://alpha-turf.com/')->assertOk();
        $this->getJson($url . '/blocks')->assertOk()->assertJsonPath('data.0.by', 'Boss')->assertJsonPath('data.0.to_by', 'Boss')->assertJsonPath('data.0.note', 'secret note');
        $this->post('http://localhost/super-admin/clients/1/block', ['reason' => 'terms'])->assertStatus(422);
    }

    public function test_renew_unblocks_an_overdue_client(): void
    {
        $this->asSuper();
        $t = $this->client();
        $this->post("/super-admin/clients/{$t->id}/block", ['reason' => 'payment'])->assertSessionHasNoErrors();
        $this->post("/super-admin/clients/{$t->id}/renew", ['plan_id' => 2, 'months' => 1, 'amount' => 10])->assertSessionHasNoErrors();
        $this->assertFalse($t->fresh()->isBlocked());
        $this->assertNotNull(TenantBlock::first()->unblocked_at);
        $this->getJson("/super-admin/clients/{$t->id}/payments")->assertOk()->assertJsonPath('total', 1);
    }

    public function test_client_lists_filter_and_page_in_backend(): void
    {
        $me = User::factory()->create(['role' => 'admin', 'name' => 'Main Admin']);
        User::factory()->count(16)->create(['role' => 'manager']);
        $this->actingAs($me);
        $this->get('/admin/users')->assertInertia(fn ($p) => $p->where('users.total', 17)->has('users.data', 15));
        $this->get('/admin/users?role=admin')->assertInertia(fn ($p) => $p->where('users.total', 1));
        $this->get('/admin/users?search=main+adm')->assertInertia(fn ($p) => $p->where('users.data.0.name', 'Main Admin')->has('users.data', 1));

        foreach (range(1, 18) as $i) {
            DB::table('sms_logs')->insert(['tenant_id' => 1, 'phone' => '88017000000' . sprintf('%02d', $i), 'message' => 'x', 'status' => $i > 16 ? 'failed' : 'sent', 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->get('/admin/sms')->assertInertia(fn ($p) => $p->where('logs.total', 18)->has('logs.data', 15));
        $this->get('/admin/sms?status=failed')->assertInertia(fn ($p) => $p->where('logs.total', 2));
        $this->get('/admin/sms?search=0000007')->assertInertia(fn ($p) => $p->where('logs.total', 1));

        // offer plan e na thakle purono offer er banner o jabe na
        \App\Models\Offer::create(['title' => 'Eid', 'start_date' => now()->toDateString(), 'end_date' => now()->addDay()->toDateString(), 'percent' => 10, 'is_active' => true]);
        $this->get('/')->assertInertia(fn ($p) => $p->has('offers', 1));
        Plan::find(2)->update(['features' => ['shop']]);
        $this->get('/')->assertInertia(fn ($p) => $p->has('offers', 0));
    }

    public function test_shop_dues_are_paged(): void
    {
        foreach (range(1, 22) as $i) {
            ShopSale::create(['items' => [['id' => 1, 'name' => 'Water', 'price' => 20, 'cost' => 0, 'qty' => 1]], 'total' => 20, 'cost' => 0, 'paid' => 0,
                'payment_method' => 'due', 'customer_name' => "C{$i}", 'customer_phone' => '017000000' . sprintf('%02d', $i)]);
        }
        [$list, $total] = \App\Services\ShopStats::dueList('', 2, 'shop_page');
        $this->assertSame([22, 2, 440.0], [$list->total(), $list->count(), $total]);
        $this->assertStringContainsString('shop_page=1', $list->previousPageUrl());
        $this->assertSame(1, \App\Services\ShopStats::dueList('C22', 1)[0]->total());
    }
}
