<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Shop: paani / cold drinks bikri. Bikrir taka incomes table e jay, tai dashboard/report e nije thekei ashe.
    public function up(): void
    {
        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80)->unique();
            $t->decimal('price', 10, 2);
            $t->unsignedInteger('stock')->nullable(); // null = stock hishab rakha hoy na
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('shop_sales', function (Blueprint $t) {
            $t->id();
            $t->json('items');
            $t->decimal('total', 12, 2);
            $t->string('payment_method', 20)->default('cash');
            $t->foreignId('income_id')->nullable()->constrained('incomes')->nullOnDelete();
            $t->string('sold_by', 100)->nullable();
            $t->timestamps();
            $t->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_sales');
        Schema::dropIfExists('products');
    }
};
