<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Due collect er somoy discount: price oi poriman kome, koto discount deya holo ta ekhane thake.
    public function up(): void
    {
        if (! Schema::hasColumn('bookings', 'discount_amount')) {
            Schema::table('bookings', fn (Blueprint $t) => $t->decimal('discount_amount', 10, 2)->default(0)->after('price'));
        }
    }

    public function down(): void
    {
        Schema::table('bookings', fn (Blueprint $t) => $t->dropColumn('discount_amount'));
    }
};
