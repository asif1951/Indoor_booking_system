<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // SMS config (api key ekhane — public settings e noy, tai public page e leak hoy na)
        Schema::create('sms_settings', function (Blueprint $t) {
            $t->id();
            $t->boolean('enabled')->default(false);
            $t->string('provider', 30)->default('bulksmsbd');
            $t->string('method', 6)->default('GET');
            $t->string('url', 500)->nullable();
            $t->text('api_key')->nullable();      // encrypted
            $t->string('sender_id', 40)->nullable();
            $t->string('template', 500)->nullable();
            $t->timestamps();
        });

        Schema::create('sms_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('booking_id')->nullable()->index();
            $t->string('phone', 30);
            $t->text('message');
            $t->string('status', 12);            // sent | failed
            $t->string('response', 500)->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_logs');
        Schema::dropIfExists('sms_settings');
    }
};
