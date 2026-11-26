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
        DB::statement("
            UPDATE bookings b
            INNER JOIN recurring_slots s ON s.id = b.recurring_slot_id
            SET b.sport_id = s.sport_id
            WHERE b.sport_id IS NULL AND s.sport_id IS NOT NULL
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