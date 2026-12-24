<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // total = discount bad deyar por er taka
    public function up(): void
    {
        Schema::table('shop_sales', fn (Blueprint $t) => $t->decimal('discount', 12, 2)->default(0)->after('total'));
    }

    public function down(): void
    {
        Schema::table('shop_sales', fn (Blueprint $t) => $t->dropColumn('discount'));
    }
};
