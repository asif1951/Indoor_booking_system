<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\Tenant;
use App\Support\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Client ke chirotore muche: shob data, login, chobi ar link. Ferot ana jay na. */
class TenantEraser
{
    /** Je table onno table er upor nirbhor kore seta age. Notun tenant table hole ekhane add korte hobe (test dhore). */
    public const TABLES = [
        'push_subscriptions', 'gateway_payments', 'sms_logs', 'sms_counts', 'sms_settings', 'bookings', 'closed_dates', 'offers',
        'recurring_slots', 'manage_sports', 'grounds', 'customers', 'shop_sales', 'incomes', 'income_categories', 'expenses',
        'expense_categories', 'products', 'galleries', 'staff', 'payment_gateways', 'settings', 'visitor_days', 'users',
        'tenant_blocks', 'tenant_old_slugs', 'subscription_payments',
    ];

    /** Apnar nijer ayer hishab, tai thake (shudhu note muche) */
    public const KEPT = ['tenant_payments'];

    public static function erase(Tenant $tenant): void
    {
        $id = (int) $tenant->id;
        if ($id <= Tenancy::DEFAULT_ID) {
            throw new RuntimeException('The main site cannot be deleted.');
        }

        // age site bondho, jate muchar somoy notun booking na dhoke
        $tenant->update(['status' => 'suspended']);
        $brand = Tenancy::run($tenant, fn () => Setting::whereIn('key', ['logo', 'browser_icon'])->pluck('value')->all());

        DB::transaction(function () use ($tenant, $id) {
            DB::table('booking_payment_edits')->whereIn('booking_id', DB::table('bookings')->where('tenant_id', $id)->select('id'))->delete();
            DB::table('shop_sale_edits')->whereIn('shop_sale_id', DB::table('shop_sales')->where('tenant_id', $id)->select('id'))->delete();
            foreach (self::TABLES as $table) {
                DB::table($table)->where('tenant_id', $id)->delete();
            }
            DB::table('tenant_payments')->where('tenant_id', $id)->update(['note' => null]);
            $tenant->delete();
        });

        Tenancy::run($tenant, fn () => Setting::flushCache());

        // data muche gele tobei file; protita client er nijer folder t{id}
        try {
            array_map(fn ($path) => ImageStore::delete($path), $brand);
            Storage::disk('public')->deleteDirectory('t' . $id);
        } catch (\Throwable $e) {
            Log::error('Deleted client files could not be removed', ['tenant' => $id, 'error' => $e->getMessage()]);
        }
        Log::info('Client deleted', ['tenant' => $id]);
    }
}
