<?php

namespace Tests\Feature;

use App\Models\SuperAdmin;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantProvisioner;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    private const CHROME = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/150.0.0.0 Safari/537.36';

    private function client(string $slug, ?string $domain = null): Tenant
    {
        return TenantProvisioner::create(['name' => ucfirst($slug), 'slug' => $slug, 'domain' => $domain, 'plan_id' => 2,
            'owner_name' => 'Owner', 'owner_email' => 'o@example.com', 'owner_phone' => '01711111111'], 'Password123');
    }

    private function visits(int $tenant): int
    {
        return (int) DB::table('visitor_days')->where('tenant_id', $tenant)->sum('visits');
    }

    public function test_visits_count_only_from_a_real_browser_on_every_kind_of_address(): void
    {
        $sub = $this->client('alpha');
        $own = $this->client('beta', 'myturf.test');

        foreach ([['http://localhost', 1], ['http://alpha.localhost', $sub->id], ['http://myturf.test', $own->id]] as [$host, $id]) {
            $h = ['User-Agent' => self::CHROME];
            // shudhu page nile (scanner) gona hoy na
            $this->get($host . '/', $h)->assertOk()->assertInertia(fn ($p) => $p->where('countVisit', true));
            $this->assertSame(0, $this->visits($id));

            $r = $this->post($host . '/visit', [], $h)->assertNoContent();
            $this->assertSame(1, $this->visits($id));

            // oi browser ajke ar gona hobe na
            $cookie = $r->getCookie('vd')->getValue();
            $this->withCookie('vd', $cookie)->post($host . '/visit', [], $h)->assertNoContent();
            $this->withCookie('vd', $cookie)->get($host . '/', $h)->assertInertia(fn ($p) => $p->where('countVisit', false));
            $this->defaultCookies = [];

            foreach (['', 'Mozilla/5.0 (compatible; CensysInspect/1.1)', 'Mozilla/5.0 (l9scan/2.0; +https://leakix.net)', 'Go-http-client/2.0'] as $bot) {
                $this->post($host . '/visit', [], ['User-Agent' => $bot])->assertNoContent();
            }
            $this->assertSame(1, $this->visits($id));
        }
    }

    public function test_only_our_scripts_may_run_on_every_kind_of_address(): void
    {
        $this->client('alpha');
        $this->client('beta', 'myturf.test');
        \Illuminate\Support\Facades\Vite::useHotFile(storage_path('no-dev-server'));   // npm run dev cholleo live er moto
        $seen = [];
        foreach (['http://localhost', 'http://alpha.localhost', 'http://myturf.test'] as $host) {
            $r = $this->get($host . '/')->assertOk();
            $this->assertSame(1, preg_match('/<meta http-equiv="Content-Security-Policy" content="script-src \'self\' \'nonce-(\w+)\'">/', $r->getContent(), $m));
            $this->assertLessThan(strpos($r->getContent(), '<script'), strpos($r->getContent(), $m[0]));
            $seen[] = $m[1];
            preg_match_all('/<script(?![^>]*ld\+json)[^>]*>/', $r->getContent(), $tags);
            $this->assertNotEmpty($tags[0]);
            foreach ($tags[0] as $tag) {
                $this->assertStringContainsString('nonce="' . $m[1] . '"', $tag);
            }
        }
        $this->assertCount(3, array_unique($seen));
    }

    public function test_changing_the_password_ends_other_logins(): void
    {
        $t = $this->client('alpha');
        $user = Tenancy::run($t, fn () => User::firstOrFail());
        $login = 'http://alpha.localhost/' . config('app.admin_login_path');
        $this->post($login, ['email' => $user->email, 'password' => 'Password123', 'remember' => true])->assertRedirect();
        $this->get('http://alpha.localhost/admin/account')->assertOk();
        $token = $user->fresh()->remember_token;

        // nije bodlale nijer login thake
        $this->put('http://alpha.localhost/admin/account/password', ['current_password' => 'Password123', 'password' => 'NewPassword1', 'password_confirmation' => 'NewPassword1'])->assertSessionHasNoErrors();
        Auth::forgetGuards();
        $this->get('http://alpha.localhost/admin/account')->assertOk();
        $this->assertNotSame($token, Tenancy::run($t, fn () => User::firstOrFail())->remember_token);

        // onno jayga theke bodlale ei login shesh
        Tenancy::run($t, fn () => User::firstOrFail()->forceFill(['password' => 'Another12345'])->save());
        Auth::forgetGuards();
        $this->get('http://alpha.localhost/admin/account')->assertNotFound();
        $this->assertGuest();
    }

    public function test_super_admin_password_change_ends_other_logins_but_open_panel_survives_a_client_change(): void
    {
        $s = SuperAdmin::create(['name' => 'S', 'email' => 's@example.com', 'password' => 'Password123']);
        $t = $this->client('alpha');
        $this->post('http://localhost/super-admin/login', ['email' => 's@example.com', 'password' => 'Password123'])->assertRedirect();
        $this->post("http://localhost/super-admin/clients/{$t->id}/open")->assertRedirect();
        $this->get('http://localhost/admin/account')->assertOk();
        Tenancy::run($t, fn () => User::firstOrFail()->forceFill(['password' => 'Another12345'])->save());
        Auth::forgetGuards();
        $this->get('http://localhost/admin/account')->assertOk();

        $s->fresh()->update(['password' => 'Different123']);
        Auth::forgetGuards();
        $this->get('http://localhost/super-admin/clients')->assertRedirect('http://localhost/super-admin/login');
    }

    public function test_a_client_login_does_not_work_on_another_client(): void
    {
        $a = $this->client('alpha');
        $this->client('beta', 'myturf.test');
        $email = Tenancy::run($a, fn () => User::firstOrFail())->email;
        $this->post('http://alpha.localhost/' . config('app.admin_login_path'), ['email' => $email, 'password' => 'Password123'])->assertRedirect();
        foreach (['http://myturf.test', 'http://localhost'] as $host) {   // ek-i session cookie onno site e nileo
            Auth::forgetGuards();
            $this->get($host . '/admin/account')->assertNotFound();
        }
        $this->get('http://myturf.test/super-admin/login')->assertNotFound();
    }

    public function test_login_guessing_is_slowed_and_limits_do_not_share_a_counter(): void
    {
        $login = 'http://localhost/' . config('app.admin_login_path');
        for ($i = 0; $i < 5; $i++) {
            $this->post($login, ['email' => 'x@example.com', 'password' => 'bad'])->assertSessionHasErrors('email');
        }
        $this->travel(2)->minutes();
        $this->post($login, ['email' => 'x@example.com', 'password' => 'bad']);
        $this->assertStringContainsString('seconds', session('errors')->first('email'));

        for ($i = 0; $i < 12; $i++) {
            $this->post('http://localhost/slots/hold');
        }
        $this->assertNotSame(429, $this->post('http://localhost/booking/quick')->status());
    }
}
