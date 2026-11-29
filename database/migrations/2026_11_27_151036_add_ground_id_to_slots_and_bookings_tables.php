<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $defaultId = DB::table('grounds')->where('name', 'Ground 1')->value('id');

        if (! $defaultId) {
            $defaultId = DB::table('grounds')->insertGetId([
                'name' => 'Ground 1',
                'is_active' => true,
                'sort_order' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (! Schema::hasColumn('recurring_slots', 'ground_id')) {
            Schema::table('recurring_slots', function (Blueprint $table) use ($defaultId) {
                $table->foreignId('ground_id')
                    ->default($defaultId)
                    ->after('id')
                    ->constrained('grounds')
                    ->cascadeOnDelete();
            });
        }

        if (! Schema::hasColumn('bookings', 'ground_id')) {
            Schema::table('bookings', function (Blueprint $table) use ($defaultId) {
                $table->foreignId('ground_id')
                    ->default($defaultId)
                    ->after('id')
                    ->constrained('grounds')
                    ->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('bookings', 'ground_id')) {
            Schema::table('bookings', function (Blueprint $table) {
                $table->dropConstrainedForeignId('ground_id');
            });
        }

        if (Schema::hasColumn('recurring_slots', 'ground_id')) {
            Schema::table('recurring_slots', function (Blueprint $table) {
                $table->dropConstrainedForeignId('ground_id');
            });
        }
    }
};