<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manage_sports', function (Blueprint $table) {
            $table->foreignId('ground_id')
                ->nullable()
                ->after('id')
                ->constrained('grounds')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('manage_sports', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ground_id');
        });
    }
};