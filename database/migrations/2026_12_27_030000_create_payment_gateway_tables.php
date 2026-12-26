<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // API key alada table e (encrypted): public settings er sathe kokhono jabe na
        Schema::create('payment_gateways', function (Blueprint $t) {
            $t->id();
            $t->string('gateway', 20)->unique();
            $t->boolean('enabled')->default(false);
            $t->boolean('sandbox')->default(true);
            $t->text('credentials')->nullable();
            $t->timestamps();
        });

        Schema::create('gateway_payments', function (Blueprint $t) {
            $t->id();
            $t->string('token', 48)->unique();
            $t->string('gateway', 20);
            $t->string('order_id', 32)->unique();
            $t->string('gateway_ref', 120)->nullable();
            $t->decimal('amount', 10, 2);
            $t->string('status', 20)->default('initiated'); // initiated|booked|failed|paid_unbooked
            $t->string('trx_id', 64)->nullable()->unique();
            $t->json('booking_ids');
            $t->string('voucher_code', 30);
            $t->string('note', 255)->nullable();
            $t->timestamps();
            $t->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gateway_payments');
        Schema::dropIfExists('payment_gateways');
    }
};
