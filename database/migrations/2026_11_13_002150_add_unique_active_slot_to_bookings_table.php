<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            // Generated column — pending/confirmed booking er unique key
            $table->string('active_key', 120)
                ->nullable()
                ->storedAs("CASE WHEN status IN ('pending','confirmed') THEN CONCAT(recurring_slot_id, '::', booking_date) ELSE NULL END");

            // Unique index — ek slot + ek date e ekta active booking only
            $table->unique('active_key', 'uniq_active_slot');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropUnique('uniq_active_slot');
            $table->dropColumn('active_key');
        });
    }
};