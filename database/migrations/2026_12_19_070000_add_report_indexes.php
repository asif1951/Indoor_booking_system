<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Report / dashboard date-range query gulo fast korar jonno
    public function up(): void
    {
        if (! Schema::hasIndex('incomes', 'incomes_income_date_index')) {
            Schema::table('incomes', fn (Blueprint $t) => $t->index('income_date', 'incomes_income_date_index'));
        }
        if (! Schema::hasIndex('bookings', 'bookings_date_ground_index')) {
            Schema::table('bookings', fn (Blueprint $t) => $t->index(['booking_date', 'ground_id'], 'bookings_date_ground_index'));
        }
    }

    public function down(): void
    {
        Schema::table('incomes', fn (Blueprint $t) => $t->dropIndex('incomes_income_date_index'));
        Schema::table('bookings', fn (Blueprint $t) => $t->dropIndex('bookings_date_ground_index'));
    }
};
