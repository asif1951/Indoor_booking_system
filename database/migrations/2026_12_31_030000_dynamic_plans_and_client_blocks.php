<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Plan on/off kora jay, ar client block er karon + history. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $t) {
            $t->boolean('is_active')->default(true);
            $t->index(['price_monthly', 'id']);
        });
        Schema::table('tenants', function (Blueprint $t) {
            $t->string('block_reason', 20)->nullable();
            $t->string('block_message', 300)->nullable();   // client nije dekhe
            $t->timestamp('blocked_at')->nullable();
        });
        Schema::table('tenant_payments', fn (Blueprint $t) => $t->index('plan_id'));

        // Ek block = ek row (kokhon, keno, ke; abar kokhon khola holo)
        Schema::create('tenant_blocks', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id');
            $t->string('reason', 20);
            $t->string('message', 300)->nullable();
            $t->string('note', 300)->nullable();            // shudhu super admin dekhe
            $t->string('blocked_by', 120)->nullable();
            $t->timestamp('blocked_at')->nullable();
            $t->string('unblocked_by', 120)->nullable();
            $t->timestamp('unblocked_at')->nullable();
            $t->index(['tenant_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_blocks');
        Schema::table('tenant_payments', fn (Blueprint $t) => $t->dropIndex(['plan_id']));
        Schema::table('tenants', fn (Blueprint $t) => $t->dropColumn(['block_reason', 'block_message', 'blocked_at']));
        Schema::table('plans', function (Blueprint $t) {
            $t->dropIndex(['price_monthly', 'id']);
            $t->dropColumn('is_active');
        });
    }
};
