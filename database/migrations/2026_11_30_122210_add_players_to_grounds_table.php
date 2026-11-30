<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('grounds', function (Blueprint $table) {
            $table->string('players', 30)->nullable()->after('location');
        });

        // purono ground gulor players khali thakle default 5 v 5 boshiye dei
        DB::table('grounds')->whereNull('players')->update(['players' => '5 v 5']);
    }

    public function down(): void
    {
        Schema::table('grounds', function (Blueprint $table) {
            $table->dropColumn('players');
        });
    }
};