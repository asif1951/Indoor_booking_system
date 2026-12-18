<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Pending booking count (admin badge, har 5s) er query fast korar jonno
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->index('status', 'bookings_status_index');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropIndex('bookings_status_index');
        });
    }
};
