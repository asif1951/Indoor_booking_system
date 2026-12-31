<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Super admin er number: client ekhane taka pathay
        Schema::create('billing_methods', function (Blueprint $t) {
            $t->id();
            $t->string('name', 40);
            $t->string('number', 60);
            $t->string('type', 40)->nullable();          // Personal / Merchant / Bank account
            $t->string('instructions', 500)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        // Super admin er nijer merchant API (client der booking gateway theke alada)
        Schema::create('billing_gateways', function (Blueprint $t) {
            $t->id();
            $t->string('gateway', 20)->unique();
            $t->boolean('enabled')->default(false);
            $t->boolean('sandbox')->default(true);
            $t->text('credentials')->nullable();
            $t->timestamps();
        });

        Schema::create('subscription_payments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->unsignedBigInteger('plan_id');
            $t->unsignedSmallInteger('months');
            $t->decimal('amount', 10, 2);
            $t->string('method', 40);
            $t->string('gateway', 20)->nullable();       // null = hate pathano, na hole bkash / nagad
            $t->string('status', 20);                    // pending|approved|rejected | initiated|failed (gateway)
            $t->string('trx_id', 64)->nullable();
            $t->string('trx_key', 64)->nullable()->unique(); // ek transaction ID duibar cholbe na
            $t->string('sender', 30)->nullable();
            $t->string('note', 255)->nullable();
            $t->string('token', 48)->unique();
            $t->string('order_id', 32)->unique();
            $t->string('gateway_ref', 120)->nullable();
            $t->unsignedBigInteger('tenant_payment_id')->nullable();
            $t->string('decided_by', 120)->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'id']);
            $t->index(['tenant_id', 'status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_payments');
        Schema::dropIfExists('billing_gateways');
        Schema::dropIfExists('billing_methods');
    }
};
