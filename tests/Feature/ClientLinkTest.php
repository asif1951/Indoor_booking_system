<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\SuperAdmin;
use App\Models\Tenant;
use App\Services\TenantProvisioner;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ClientLinkTest extends TestCase
{
    use RefreshDatabase;

    private function client(string $name, string $slug): Tenant
    {
        return TenantProvisioner::create(['name' => $name, 'slug' => $slug, 'domain' => null, 'plan_id' => 2,
            'owner_name' => 'Owner', 'owner_email' => 'o@example.com', 'owner_phone' => '01711111111'], 'Password123');
    }

    private function save(Tenant $t, array $more)
    {
        return $this->put("http://localhost/super-admin/clients/{$t->id}", $more + ['name' => $t->name, 'slug' => $t->slug, 'plan_id' => 2, 'owner_name' => 'Owner']);
    }

    public function test_old_links_open_the_new_one(): void
    {
        $this->actingAs(SuperAdmin::create(['name' => 'S', 'email' => 's@example.com', 'password' => 'Password123']), 'super');
        $a = $this->client('Alpha', 'alpha');
        $b = $this->client('Beta', 'beta');
        $this->get('http://alpha.localhost/')->assertOk();

        $this->save($a, ['slug' => 'alpha-two'])->assertSessionHasNoErrors();
        $this->get('http://alpha-two.localhost/')->assertOk()->assertSee('http://alpha-two.localhost', false);
        $r = $this->get('http://alpha.localhost/gallery?page=2')->assertStatus(301)->assertRedirect('http://alpha-two.localhost/gallery?page=2');
        $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
        $this->get('http://alpha.localhost/' . config('app.admin_login_path'))->assertRedirect('http://alpha-two.localhost/' . config('app.admin_login_path'));
        $this->get('http://alpha.localhost/about', ['X-Inertia' => 'true'])->assertStatus(409)->assertHeader('X-Inertia-Location', 'http://alpha-two.localhost/about');

        // duibar bodlaleo prothom link sorasori shesh link e jay
        $a->refresh();
        $this->save($a, ['slug' => 'alpha-three'])->assertSessionHasNoErrors();
        $this->get('http://alpha.localhost/')->assertRedirect('http://alpha-three.localhost/');
        $this->get('http://alpha-two.localhost/')->assertRedirect('http://alpha-three.localhost/');

        // purono link onno client nite pare na, nijer ta nije ferot nite pare
        $this->save($b, ['slug' => 'alpha'])->assertSessionHasErrors('slug');
        $this->save($b, ['slug' => 'alpha-three'])->assertSessionHasErrors('slug');
        $this->save($b, ['slug' => 'cpanel'])->assertSessionHasErrors('slug');
        $this->save($a->refresh(), ['slug' => 'alpha'])->assertSessionHasNoErrors();
        $this->get('http://alpha.localhost/')->assertOk();
        $this->get('http://alpha-three.localhost/')->assertRedirect('http://alpha.localhost/');
        $this->get('http://nobody.localhost/')->assertNotFound();
    }

    public function test_business_name_reaches_the_website_unless_the_client_chose_one(): void
    {
        $this->actingAs(SuperAdmin::create(['name' => 'S', 'email' => 's@example.com', 'password' => 'Password123']), 'super');
        $a = $this->client('Alpha', 'alpha');
        $this->save($a, ['name' => 'Alpha Arena'])->assertSessionHasNoErrors();
        $this->get('http://alpha.localhost/')->assertOk()->assertSee('Alpha Arena');
        $this->assertSame('alpha', $a->fresh()->slug);

        Tenancy::run($a, fn () => Setting::set('site_name', 'Own Name'));
        $this->save($a->refresh(), ['name' => 'Third Name'])->assertSessionHasNoErrors();
        $this->assertSame('Own Name', Tenancy::run($a, fn () => Setting::get('site_name')));

        // main site save kora jay
        $this->save(Tenant::find(1), ['name' => 'Main New'])->assertSessionHasNoErrors();
        $this->assertSame('main', Tenant::find(1)->slug);
    }

    public function test_normal_visit_does_not_look_for_old_links(): void
    {
        $this->client('Alpha', 'alpha');
        DB::enableQueryLog();
        $this->get('http://alpha.localhost/about')->assertOk();
        $this->assertSame([], array_filter(array_column(DB::getQueryLog(), 'query'), fn ($q) => str_contains($q, 'tenant_old_slugs')));
    }
}
