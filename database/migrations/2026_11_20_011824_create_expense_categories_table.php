<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('icon', 20)->nullable();      // emoji
            $table->string('color', 20)->nullable();     // hex color
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Default categories
        DB::table('expense_categories')->insert([
            ['name' => 'Electricity Bill', 'icon' => '💡', 'color' => '#f59e0b', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Staff Salary',     'icon' => '👥', 'color' => '#3b82f6', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Maintenance',      'icon' => '🔧', 'color' => '#10b981', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Water Bill',       'icon' => '💧', 'color' => '#06b6d4', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Internet',         'icon' => '🌐', 'color' => '#8b5cf6', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Other',            'icon' => '📋', 'color' => '#64748b', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_categories');
    }
};