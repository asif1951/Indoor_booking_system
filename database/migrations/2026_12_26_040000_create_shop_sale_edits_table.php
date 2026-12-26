<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Shop sale edit er history: ke, kokhon, ager ar porer sale.
    public function up(): void
    {
        Schema::create('shop_sale_edits', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('shop_sale_id')->index();
            $t->string('edited_by', 150);
            $t->json('before');
            $t->json('after');
            $t->string('note', 200)->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_sale_edits');
    }
};
