<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Ground create na kora thakleo slot/booking create kora jabe (ground_id = null).
return new class extends Migration
{
    public function up(): void
    {
        foreach (['recurring_slots', 'bookings'] as $tableName) {
            if (Schema::hasColumn($tableName, 'ground_id')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->unsignedBigInteger('ground_id')->nullable()->default(null)->change();
                });
            }
        }
    }

    public function down(): void
    {
        // Intentionally left empty: restoring NOT NULL would fail if null rows exist.
    }
};
