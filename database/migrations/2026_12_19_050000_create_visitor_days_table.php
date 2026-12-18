<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Din-wise visitor count (ekta browser ekdin e ekbar) — table chhoto thake, tai counter ekdom fast
    public function up(): void
    {
        Schema::create('visitor_days', function (Blueprint $table) {
            $table->date('visit_date')->primary();
            $table->unsignedInteger('visits')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visitor_days');
    }
};
