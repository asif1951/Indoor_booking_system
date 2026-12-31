<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\SuperAdmin;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantProvisioner;
use App\Support\Tenancy;
use App\Support\Theme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class ClientDealTest extends TestCase
{
    use RefreshDatabase;

    private Plan $basic;

    protected function setUp(): void
    {
        parent::setUp();
        $this->basic = Plan::create(['name' => 'Tiny', 'price_monthly' => 1000, 'price_yearly' => 10000, 'features' => ['manual_booking'], 'is_active' => true]);
        $this->actingAs(SuperAdmin::create(['name' => 'S', 'email' => 's@example.com', 'password' => 'Password123']), 'super');
    }

    private function client(string $slug): Tenant
    {
        return TenantProvisioner::create(['name' => ucfirst($slug), 'slug' => $slug, 'domain' => null, 'plan_id' => $this->basic->id,
            'owner_name' => 'Owner', 'owner_email' => 'o@example.com', 'owner_phone' => '01711111111'], 'Password123');
    }

    private function save(Tenant $t, array $more)
    {
        return $this->put("http://localhost/super-admin/clients/{$t->id}", $more + ['name' => $t->name, 'plan_id' => $this->basic->id, 'owner_name' => 'Owner']);
    }

    private function open(Tenant $t, string $path): int
    {
        Auth::forgetGuards();
        $this->actingAs(Tenancy::run($t, fn () => User::firstOrFail()));

        return $this->get("http://{$t->slug}.localhost$path")->status();
    }

    public function test_extra_features_reach_one_client_only_and_at_once(): void
    {
        $a = $this->client('alpha');
        $b = $this->client('beta');
        $this->assertSame(403, $this->open($a, '/admin/offers'));

        $this->save($a, ['extra_features' => ['offers', 'gallery']])->assertSessionHasNoErrors();
        $this->assertSame(200, $this->open($a, '/admin/offers'));
        $this->assertSame(403, $this->open($a, '/admin/staff'));
        $this->assertSame(403, $this->open($b, '/admin/offers'));

        // onno kichu save korle extra thake; tick tulle bondho
        $this->save($a, ['owner_phone' => '01800000000'])->assertSessionHasNoErrors();
        $this->assertSame(['offers', 'gallery'], $a->fresh()->extra_features);
        $this->save($a, ['extra_features' => []])->assertSessionHasNoErrors();
        $this->assertNull($a->fresh()->extra_features);
        $this->assertSame(403, $this->open($a, '/admin/offers'));
        $this->save($a, ['extra_features' => ['hack']])->assertSessionHasErrors('extra_features.0');
    }

    public function test_discount_is_saved_checked_and_removed(): void
    {
        $a = $this->client('alpha');
        $this->save($a, ['discount_type' => 'percent', 'discount_value' => 120])->assertSessionHasErrors('discount_value');
        $this->save($a, ['discount_type' => 'percent', 'discount_value' => 20])->assertSessionHasNoErrors();
        $this->get('http://localhost/super-admin/clients?search=Alpha')->assertInertia(fn ($p) => $p->where('clients.data.0.discount_type', 'percent')->where('clients.data.0.discount_value', 20));
        $this->save($a, ['discount_type' => 'fixed', 'discount_value' => 300])->assertSessionHasNoErrors();
        $this->assertSame(['fixed', 300.0], [$a->fresh()->discount_type, $a->fresh()->discount_value]);
        $this->save($a, ['discount_type' => null, 'discount_value' => 300])->assertSessionHasNoErrors();
        $this->assertNull($a->fresh()->discount_value);
    }

    public function test_own_color_needs_the_feature_and_reaches_every_page(): void
    {
        $a = $this->client('alpha');
        $admin = Tenancy::run($a, fn () => User::firstOrFail());
        $send = fn (string $color) => $this->actingAs($admin)->post('http://alpha.localhost/admin/settings', ['site_name' => 'Alpha', 'theme_color' => $color, 'advance_mode' => 'percent', 'advance_value' => 50]);

        $send('#ff00aa')->assertSessionHasNoErrors();
        $this->get('http://alpha.localhost/')->assertSee(Theme::css(), false);

        $this->save($a, ['extra_features' => ['theme']]);
        $send('#ff00aa')->assertSessionHasNoErrors();
        $send('red;}body{')->assertSessionHasErrors('theme_color');
        foreach (['/', '/about', '/contact', '/admin/settings'] as $path) {
            $this->get('http://alpha.localhost' . $path)->assertOk()->assertSee(Theme::css('#ff00aa'), false);
        }
        $this->get('http://localhost/super-admin/clients')->assertSee(Theme::css(), false);

        // feature chole gele default rong
        $this->save($a, ['extra_features' => []]);
        $this->get('http://alpha.localhost/')->assertSee(Theme::css(), false);
    }

    public function test_every_color_stays_readable(): void
    {
        $lum = function (string $rgb) {
            [$r, $g, $b] = array_map(fn ($v) => ($v /= 255) <= .04045 ? $v / 12.92 : (($v + .055) / 1.055) ** 2.4, explode(' ', $rgb));

            return .2126 * $r + .7152 * $g + .0722 * $b;
        };
        foreach ([...Theme::COLORS, '#ffff00', '#00ffff', '#ffffff', '#000000', '#00ff00', '#ff0000'] as $c) {
            $s = Theme::scale($c);
            $this->assertGreaterThanOrEqual(4.5, 1.05 / ($lum($s[600]) + .05), $c);
            $this->assertGreaterThanOrEqual(4.5, ($lum($s[50]) + .05) / ($lum($s[700]) + .05), $c);
        }
    }
}
