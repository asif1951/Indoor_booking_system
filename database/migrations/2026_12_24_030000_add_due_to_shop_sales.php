<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Shop baki: due = total - paid. Hate pawa taka-i shudhu Income e jay.
    public function up(): void
    {
        Schema::table('shop_sales', function (Blueprint $t) {
            $t->decimal('paid', 12, 2)->default(0)->after('total');
            $t->string('customer_name', 100)->nullable()->after('payment_method');
            $t->string('customer_phone', 20)->nullable()->after('customer_name');
            $t->index('customer_phone');
        });
        Schema::table('incomes', function (Blueprint $t) {
            $t->unsignedBigInteger('shop_sale_id')->nullable()->index();
        });

        // ager sob sale puro paid
        DB::table('shop_sales')->update(['paid' => DB::raw('total')]);
        foreach (DB::table('shop_sales')->whereNotNull('income_id')->get(['id', 'income_id']) as $s) {
            DB::table('incomes')->where('id', $s->income_id)->update(['shop_sale_id' => $s->id]);
        }
    }

    public function down(): void
    {
        Schema::table('incomes', fn (Blueprint $t) => $t->dropColumn('shop_sale_id'));
        Schema::table('shop_sales', fn (Blueprint $t) => $t->dropColumn(['paid', 'customer_name', 'customer_phone']));
    }
};
