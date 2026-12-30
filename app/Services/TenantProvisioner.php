<?php

namespace App\Services;

use App\Models\ExpenseCategory;
use App\Models\Ground;
use App\Models\IncomeCategory;
use App\Models\Setting;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy;
use Illuminate\Support\Facades\DB;

/** Notun client: tenant + owner login + shuru korar moto default data. Baki shob client nije Settings theke boshay. */
class TenantProvisioner
{
    public static function create(array $data, string $password): Tenant
    {
        return DB::transaction(function () use ($data, $password) {
            $tenant = Tenant::create($data + ['status' => 'active']);

            Tenancy::run($tenant, function () use ($tenant, $password) {
                (new User)->forceFill([
                    'name' => $tenant->owner_name, 'email' => $tenant->owner_email, 'password' => $password,
                    'role' => 'admin', 'email_verified_at' => now(),
                ])->save();

                $phone = (string) $tenant->owner_phone;
                $rows = [];
                foreach ([
                    'site_name' => $tenant->name,
                    'contact_phone' => $phone,
                    'contact_phones' => json_encode($phone === '' ? [] : [['label' => 'Primary', 'number' => $phone]]),
                    'advance_mode' => 'percent',
                    'advance_value' => '100',
                ] as $k => $v) {
                    $rows[] = ['tenant_id' => $tenant->id, 'key' => $k, 'value' => (string) $v, 'created_at' => now(), 'updated_at' => now()];
                }
                Setting::insert($rows);
                Setting::flushCache();

                Ground::create(['name' => 'Ground 1', 'location' => '', 'players' => '', 'is_active' => true, 'sort_order' => 1]);
                foreach (['Electricity', 'Salary', 'Maintenance', 'Cleaning', 'Other'] as $name) {
                    ExpenseCategory::create(['name' => $name]);
                }
                foreach (['Sponsorship', 'Other'] as $name) {
                    IncomeCategory::create(['name' => $name]);
                }
            });

            return $tenant;
        });
    }
}
