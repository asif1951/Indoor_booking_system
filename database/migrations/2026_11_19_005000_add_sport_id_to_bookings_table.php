<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->foreignId('sport_id')
                ->nullable()
                ->after('recurring_slot_id')
                ->constrained('manage_sports')
                ->nullOnDelete();

            $table->index('sport_id');
        });

        // Backfill existing bookings from their slot's sport_id
        // (MySQL + SQLite dui-te chole — JOIN-UPDATE shudhu MySQL e chole)
        DB::statement("
            UPDATE bookings
            SET sport_id = (SELECT s.sport_id FROM recurring_slots s WHERE s.id = bookings.recurring_slot_id)
            WHERE sport_id IS NULL
              AND EXISTS (SELECT 1 FROM recurring_slots s WHERE s.id = bookings.recurring_slot_id AND s.sport_id IS NOT NULL)
        ");
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropForeign(['sport_id']);
            $table->dropIndex(['sport_id']);
            $table->dropColumn('sport_id');
        });
    }
};