<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
{
    Schema::create('income_categories', function (Blueprint $table) {
        $table->id();
        $table->string('name')->unique();
        $table->string('icon', 8)->nullable();
        $table->string('color', 9)->default('#10b981');
        $table->boolean('is_active')->default(true);
        $table->timestamps();
    });
}

public function down(): void
{
    Schema::dropIfExists('income_categories');
}
};
