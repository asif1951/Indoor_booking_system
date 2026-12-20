<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $this->get('/admin/login')->assertStatus(200);
    }

    public function test_users_can_authenticate_with_correct_password(): void
    {
        $user = User::factory()->create(['role' => 'admin']);

        $this->post('/admin/login', ['email' => $user->email, 'password' => 'password']);

        $this->assertAuthenticated();
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->post('/admin/login', ['email' => $user->email, 'password' => 'wrong-password']);

        $this->assertGuest();
    }

    public function test_login_is_locked_after_repeated_failures(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 6; $i++) {
            $this->post('/admin/login', ['email' => $user->email, 'password' => 'wrong-password']);
        }
        // sothik password diye o lock thakbe
        $this->post('/admin/login', ['email' => $user->email, 'password' => 'password']);

        $this->assertGuest();
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/logout');

        $this->assertGuest();
    }

    public function test_admin_area_is_closed_to_guests_and_non_admins(): void
    {
        $this->get('/admin/settings')->assertRedirect();

        $user = User::factory()->create(['role' => 'user']);
        $this->actingAs($user)->get('/admin/settings')->assertStatus(403);
    }
}
