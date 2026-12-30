<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Prothom admin toiri kore. Name / email / password / role .env theke ashe:
 *   ADMIN_NAME, ADMIN_EMAIL, ADMIN_PASSWORD, ADMIN_ROLE
 * Ei user age thakle kichu bodlay na (ager password hariye jabe na).
 */
class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $cfg = config('seeding.admin');

        if (empty($cfg['email']) || empty($cfg['password'])) {
            $this->command?->error('ADMIN_EMAIL ar ADMIN_PASSWORD .env e set koro, tarpor abar seed chalao. Kono user toiri hoyni.');

            return;
        }

        \App\Support\Tenancy::set(\App\Models\Tenant::find(\App\Support\Tenancy::DEFAULT_ID));

        $email = strtolower(trim($cfg['email']));
        $role  = in_array($cfg['role'], ['admin', 'manager'], true) ? $cfg['role'] : 'admin';

        $existing = User::where('email', $email)->first();
        if ($existing) {
            $this->command?->info("User already exists, not changed: {$existing->email}");

            return;
        }

        $user = new User();
        $user->forceFill([
            'name'              => $cfg['name'] ?: 'Admin',
            'email'             => $email,
            'password'          => Hash::make($cfg['password']),
            'role'              => $role,
            'email_verified_at' => now(), // dashboard route e 'verified' lage
        ])->save();

        $this->command?->info("User created: {$user->email} ({$user->role})");
    }
}
