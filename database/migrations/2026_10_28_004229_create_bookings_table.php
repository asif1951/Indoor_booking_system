<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->string('customer_name');
            $table->string('customer_phone', 30);
            $table->foreignId('recurring_slot_id')
                ->constrained()
                ->restrictOnDelete();
            $table->date('booking_date');
            $table->decimal('price', 10, 2);
            $table->string('booking_code')->unique();
            $table->enum('status', ['pending', 'confirmed', 'cancelled'])
                ->default('confirmed');
            $table->timestamps();

            $table->index(['booking_date', 'status']);
            // Production-এ duplicate booking protection:
            $table->unique(['recurring_slot_id', 'booking_date', 'status'], 'slot_date_status_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};