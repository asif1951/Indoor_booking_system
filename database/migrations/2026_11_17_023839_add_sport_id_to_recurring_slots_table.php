<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recurring_slots', function (Blueprint $table) {
            $table->foreignId('sport_id')
                ->nullable()
                ->after('id')
                ->constrained('manage_sports')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('recurring_slots', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sport_id');
        });
    }
};