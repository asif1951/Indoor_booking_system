<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Free booking (payment_method = free): ke dilo ar keno
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $t) {
            $t->string('free_reason', 200)->nullable()->after('payment_method');
            $t->string('free_by', 150)->nullable()->after('free_reason');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', fn (Blueprint $t) => $t->dropColumn(['free_reason', 'free_by']));
    }
};
