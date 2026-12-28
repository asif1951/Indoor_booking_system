<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicPageWeightTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_pages_do_not_carry_admin_or_login_urls(): void
    {
        foreach (['/', '/about', '/contact', '/gallery'] as $url) {
            $html = $this->get($url)->assertOk()->assertHeaderMissing('Link')->getContent();
            $this->assertStringContainsString('"gallery":', $html);
            $this->assertStringNotContainsString('admin.shop', $html);
            $this->assertStringNotContainsString('"login"', $html);
        }
    }

    public function test_login_page_and_signed_in_users_get_every_route(): void
    {
        $this->get(route('login'))->assertOk()->assertSee('admin.shop.index', false)->assertSee('"dashboard"', false);
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get('/')->assertSee('admin.shop.index', false);
    }
}
