<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Payment edit er history: ke, kokhon, ager ar porer discount / paid.
    public function up(): void
    {
        Schema::create('booking_payment_edits', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('booking_id')->index(); // group er sobcheye choto id
            $t->string('edited_by', 150);
            $t->decimal('old_discount', 10, 2);
            $t->decimal('old_paid', 10, 2);
            $t->decimal('new_discount', 10, 2);
            $t->decimal('new_paid', 10, 2);
            $t->string('note', 200)->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_payment_edits');
    }
};
