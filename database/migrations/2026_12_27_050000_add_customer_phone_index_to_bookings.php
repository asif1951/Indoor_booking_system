<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // customer filter / report fast rakhar jonno
        Schema::table('bookings', fn (Blueprint $t) => $t->index(['customer_phone', 'status'], 'bookings_phone_status_index'));
    }

    public function down(): void
    {
        Schema::table('bookings', fn (Blueprint $t) => $t->dropIndex('bookings_phone_status_index'));
    }
};
