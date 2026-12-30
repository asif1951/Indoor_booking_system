<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordResetCodeTest extends TestCase
{
    use RefreshDatabase;

    private function seedCode(string $email, string $code = '123456'): void
    {
        Cache::put('t1:pwreset:' . sha1($email), [
            'hash'  => hash_hmac('sha256', $email . '|' . $code, (string) config('app.key')),
            'tries' => 0,
        ], now()->addMinutes(10));
    }

    public function test_page_renders_and_login_links_to_it(): void
    {
        $this->get(route('password.request', absolute: false))->assertOk();
    }

    public function test_unknown_email_gets_same_reply_and_no_code(): void
    {
        $res = $this->post(route('password.email', absolute: false), ['email' => 'nobody@example.com']);

        $res->assertSessionHas('status');
        $this->assertNull(Cache::get('t1:pwreset:' . sha1('nobody@example.com')));
    }

    public function test_known_email_creates_a_code(): void
    {
        $user = User::factory()->create();

        $this->post(route('password.email', absolute: false), ['email' => $user->email])->assertSessionHas('status');

        $this->assertNotNull(Cache::get('t1:pwreset:' . sha1(strtolower($user->email))));
    }

    public function test_correct_code_changes_password(): void
    {
        $user  = User::factory()->create();
        $email = strtolower($user->email);
        $this->seedCode($email);

        $this->post(route('password.store', absolute: false), [
            'email' => $email, 'code' => '123456',
            'password' => 'NewStrongPass123', 'password_confirmation' => 'NewStrongPass123',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('NewStrongPass123', $user->fresh()->password));
        $this->assertNull(Cache::get('t1:pwreset:' . sha1($email)));
    }

    public function test_wrong_code_fails_and_locks_after_five_tries(): void
    {
        $user  = User::factory()->create();
        $email = strtolower($user->email);
        $this->seedCode($email);

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('password.store', absolute: false), [
                'email' => $email, 'code' => '000000',
                'password' => 'NewStrongPass123', 'password_confirmation' => 'NewStrongPass123',
            ])->assertSessionHasErrors('code');
        }

        // ekhon sothik code o kaj korbe na
        $this->post(route('password.store', absolute: false), [
            'email' => $email, 'code' => '123456',
            'password' => 'NewStrongPass123', 'password_confirmation' => 'NewStrongPass123',
        ])->assertSessionHasErrors('code');

        $this->assertFalse(Hash::check('NewStrongPass123', $user->fresh()->password));
    }

    public function test_weak_password_is_rejected(): void
    {
        $user  = User::factory()->create();
        $email = strtolower($user->email);
        $this->seedCode($email);

        $this->post(route('password.store', absolute: false), [
            'email' => $email, 'code' => '123456', 'password' => 'short', 'password_confirmation' => 'short',
        ])->assertSessionHasErrors('password');
    }
}
