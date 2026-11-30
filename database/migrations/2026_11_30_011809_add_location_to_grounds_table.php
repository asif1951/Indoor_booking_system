<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('grounds', function (Blueprint $table) {
            $table->string('location', 255)->nullable()->after('name');
            $table->index(['is_active', 'sort_order'], 'grounds_active_sort_index');
        });
    }

    public function down(): void
    {
        Schema::table('grounds', function (Blueprint $table) {
            $table->dropIndex('grounds_active_sort_index');
            $table->dropColumn('location');
        });
    }
};