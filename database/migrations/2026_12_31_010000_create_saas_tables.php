<?php

use App\Support\Features;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SaaS: plan, client (tenant), super admin. Ager shob data client #1 er hoye jay.
 */
return new class extends Migration
{
    private const TABLES = [
        'bookings', 'closed_dates', 'customers', 'expense_categories', 'expenses', 'galleries', 'gateway_payments',
        'grounds', 'income_categories', 'incomes', 'manage_sports', 'offers', 'payment_gateways', 'products',
        'push_subscriptions', 'recurring_slots', 'settings', 'shop_sales', 'sms_logs', 'sms_settings', 'staff', 'users',
    ];

    /** Age puro table e unique chhilo => ekhon protita client er bhitore unique */
    private const UNIQUES = [
        'customers' => 'phone', 'gateway_payments' => 'trx_id', 'grounds' => 'name', 'income_categories' => 'name',
        'payment_gateways' => 'gateway', 'products' => 'name', 'push_subscriptions' => 'endpoint_hash',
        'settings' => 'key', 'users' => 'email',
    ];

    private const INDEXES = [
        'bookings' => [['booking_date', 'status'], ['status', 'booking_date'], ['customer_phone', 'status'], ['status', 'due_amount'], ['created_at']],
        'closed_dates' => [['closed_date']],
        'customers' => [['updated_at']],
        'expense_categories' => [['name']],
        'expenses' => [['expense_date']],
        'galleries' => [['created_at']],
        'gateway_payments' => [['status', 'created_at']],
        'grounds' => [['is_active', 'sort_order']],
        'incomes' => [['income_date']],
        'manage_sports' => [['is_active', 'name']],
        'offers' => [['is_active', 'end_date']],
        'recurring_slots' => [['is_active', 'start_time']],
        'shop_sales' => [['created_at'], ['customer_phone']],
        'sms_logs' => [['id']],
        'sms_settings' => [['id']],
        'staff' => [['is_active']],
    ];

    /** Notun tenant index er karone ar lage na (thakle DB vul index bachte pare) */
    private const OLD_INDEXES = [
        'bookings' => ['bookings_booking_date_status_index', 'bookings_status_index', 'bookings_date_ground_index', 'bookings_due_status_index', 'bookings_phone_status_index'],
        'closed_dates' => ['closed_dates_closed_date_index'],
        'expenses' => ['expenses_expense_date_index'],
        'gateway_payments' => ['gateway_payments_status_created_at_index'],
        'grounds' => ['grounds_active_sort_index'],
        'incomes' => ['incomes_income_date_index'],
        'offers' => ['offers_is_active_end_date_index'],
        'shop_sales' => ['shop_sales_created_at_index', 'shop_sales_customer_phone_index'],
    ];

    public function up(): void
    {
        Schema::create('plans', function (Blueprint $t) {
            $t->id();
            $t->string('name', 60);
            $t->string('description', 200)->nullable();
            $t->decimal('price_monthly', 10, 2)->default(0);
            $t->decimal('price_yearly', 10, 2)->default(0);
            $t->json('features');
            $t->unsignedInteger('max_grounds')->nullable();
            $t->unsignedInteger('max_users')->nullable();
            $t->timestamps();
        });

        Schema::create('tenants', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->string('slug', 63)->unique();
            $t->string('domain', 190)->nullable()->unique();
            $t->unsignedBigInteger('plan_id');
            $t->string('status', 12)->default('active');   // active / suspended
            $t->date('expires_at')->nullable();            // null = meyad nai
            $t->string('owner_name', 120)->nullable();
            $t->string('owner_email', 190)->nullable();
            $t->string('owner_phone', 30)->nullable();
            $t->string('note', 500)->nullable();
            $t->timestamps();
            $t->index(['plan_id', 'id']);
            $t->index(['status', 'expires_at']);
            $t->index(['plan_id', 'status', 'expires_at', 'created_at'], 'tenants_overview');
            $t->index('expires_at');
            $t->index('created_at');
            $t->index('name');
            $t->index('owner_phone');
        });

        Schema::create('tenant_payments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('plan_id');
            $t->decimal('amount', 10, 2);
            $t->unsignedSmallInteger('months');
            $t->string('method', 30)->nullable();
            $t->string('note', 200)->nullable();
            $t->date('expires_at')->nullable();
            $t->timestamps();
            $t->index(['tenant_id', 'id']);
            $t->index('created_at');
        });

        Schema::create('super_admins', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password');
            $t->rememberToken();
            $t->timestamps();
        });

        $now = now();
        $all = array_keys(Features::ALL);
        $basic = ['manual_booking', 'dues', 'closed_dates', 'sports', 'gallery', 'push'];
        DB::table('plans')->insert([
            ['id' => 1, 'name' => 'Basic', 'description' => 'For a single small ground', 'price_monthly' => 1000, 'price_yearly' => 10000,
                'features' => json_encode($basic), 'max_grounds' => 1, 'max_users' => 2, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 2, 'name' => 'Premium', 'description' => 'Everything, with no limits', 'price_monthly' => 2500, 'price_yearly' => 25000,
                'features' => json_encode($all), 'max_grounds' => null, 'max_users' => null, 'created_at' => $now, 'updated_at' => $now],
        ]);
        $name = DB::table('settings')->where('key', 'site_name')->value('value');
        DB::table('tenants')->insert([
            'id' => 1, 'name' => $name ?: config('app.name'), 'slug' => 'main', 'plan_id' => 2, 'status' => 'active',
            'created_at' => $now, 'updated_at' => $now,
        ]);

        foreach (self::TABLES as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->unsignedBigInteger('tenant_id')->default(1));
            Schema::table($table, function (Blueprint $t) use ($table) {
                if ($col = self::UNIQUES[$table] ?? null) {
                    $t->unique(['tenant_id', $col], "{$table}_tenant_{$col}_unique");
                    $t->dropUnique("{$table}_{$col}_unique");
                }
                foreach (self::INDEXES[$table] ?? [] as $cols) {
                    $t->index(['tenant_id', ...$cols], "{$table}_tenant_" . implode('_', $cols) . '_index');
                }
                foreach (self::OLD_INDEXES[$table] ?? [] as $old) {
                    $t->dropIndex($old);
                }
            });
            // default tule nei: tenant_id chhara insert hole error debe, vul client e data jabe na
            if (DB::getDriverName() !== 'sqlite') {
                DB::statement("ALTER TABLE {$table} ALTER COLUMN tenant_id DROP DEFAULT");
            }
        }

        // visitor_days er primary key te tenant lage, tai notun table
        Schema::create('visitor_days_new', function (Blueprint $t) {
            $t->unsignedBigInteger('tenant_id');
            $t->date('visit_date');
            $t->unsignedInteger('visits')->default(0);
            $t->timestamps();
            $t->primary(['tenant_id', 'visit_date']);
        });
        DB::statement('INSERT INTO visitor_days_new (tenant_id, visit_date, visits, created_at, updated_at) SELECT 1, visit_date, visits, created_at, updated_at FROM visitor_days');
        Schema::drop('visitor_days');
        Schema::rename('visitor_days_new', 'visitor_days');
    }

    public function down(): void
    {
        throw new RuntimeException('Restore the database backup to undo the SaaS migration.');
    }
};
