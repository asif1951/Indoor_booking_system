<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function indexExists(string $table, string $index): bool
    {
        return count(DB::select("SHOW INDEX FROM `{$table}` WHERE Key_name = ?", [$index])) > 0;
    }

    public function up(): void
    {
        // 1) column + foreign key (age theke thakle skip)
        if (! Schema::hasColumn('incomes', 'income_category_id')) {
            Schema::table('incomes', function (Blueprint $table) {
                $table->foreignId('income_category_id')
                    ->nullable()
                    ->after('id')
                    ->constrained('income_categories')
                    ->nullOnDelete();
            });
        }

        // 2) index gulo (age theke thakle skip)
        if (! $this->indexExists('incomes', 'incomes_income_date_index')) {
            Schema::table('incomes', function (Blueprint $table) {
                $table->index('income_date');
            });
        }

        if (! $this->indexExists('incomes', 'incomes_income_category_id_income_date_index')) {
            Schema::table('incomes', function (Blueprint $table) {
                $table->index(['income_category_id', 'income_date']);
            });
        }

        // 3) purono source gulo theke category banai ar income gulo link kori
        $palette = ['#2563eb', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#ec4899', '#06b6d4', '#84cc16'];
        $i = 0;

        DB::table('incomes')
            ->whereNull('income_category_id')
            ->whereNotNull('source')
            ->where('source', '!=', '')
            ->distinct()
            ->pluck('source')
            ->each(function ($name) use (&$i, $palette) {
                $id = DB::table('income_categories')->where('name', $name)->value('id')
                    ?? DB::table('income_categories')->insertGetId([
                        'name'       => $name,
                        'icon'       => '💰',
                        'color'      => $palette[$i++ % count($palette)],
                        'is_active'  => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                DB::table('incomes')
                    ->whereNull('income_category_id')
                    ->where('source', $name)
                    ->update(['income_category_id' => $id]);
            });
    }

    public function down(): void
    {
        if ($this->indexExists('incomes', 'incomes_income_category_id_income_date_index')) {
            Schema::table('incomes', function (Blueprint $table) {
                $table->dropIndex('incomes_income_category_id_income_date_index');
            });
        }

        if (Schema::hasColumn('incomes', 'income_category_id')) {
            Schema::table('incomes', function (Blueprint $table) {
                $table->dropConstrainedForeignId('income_category_id');
            });
        }

    }
};