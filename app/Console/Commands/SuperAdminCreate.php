<?php

namespace App\Console\Commands;

use App\Models\SuperAdmin;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy;
use Illuminate\Console\Command;

class SuperAdminCreate extends Command
{
    protected $signature = 'super:create {--from-owner : Main site er prothom admin er email ar password diye} {--email=} {--name=Super Admin}';

    protected $description = 'Create a SaaS super admin';

    public function handle(): int
    {
        if ($this->option('from-owner')) {
            Tenancy::set(Tenant::findOrFail(Tenancy::DEFAULT_ID));
            $u = User::where('role', 'admin')->orderBy('id')->firstOrFail();
            if (SuperAdmin::where('email', strtolower($u->email))->exists()) {
                $this->info('Already exists, not changed.');

                return self::SUCCESS;
            }
            // password age theke-i hash kora, tai sorasori copy
            SuperAdmin::query()->toBase()->insert(['name' => $u->name, 'email' => strtolower($u->email), 'password' => $u->password, 'created_at' => now(), 'updated_at' => now()]);
            $this->info('Super admin created from the main site owner.');

            return self::SUCCESS;
        }

        $email = strtolower((string) $this->option('email'));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Give --email or --from-owner.');

            return self::FAILURE;
        }
        $password = (string) $this->secret('Password (10+ characters)');
        if (strlen($password) < 10) {
            $this->error('Password is too short.');

            return self::FAILURE;
        }
        SuperAdmin::create(['name' => $this->option('name'), 'email' => $email, 'password' => $password]);
        $this->info('Super admin created.');

        return self::SUCCESS;
    }
}
