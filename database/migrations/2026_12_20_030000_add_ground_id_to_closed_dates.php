<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('closed_dates', function (Blueprint $table) {
            // null = shob ground bondho; value = shudhu oi ground bondho
            $table->unsignedBigInteger('ground_id')->nullable()->after('closed_date');
            $table->dropUnique('closed_dates_closed_date_unique');
            $table->unique(['closed_date', 'ground_id'], 'closed_dates_date_ground_unique');
        });
    }

    public function down(): void
    {
        Schema::table('closed_dates', function (Blueprint $table) {
            $table->dropUnique('closed_dates_date_ground_unique');
            $table->dropColumn('ground_id');
            $table->unique('closed_date');
        });
    }
};
