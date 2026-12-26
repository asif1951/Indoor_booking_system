<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // start_time/end_time null = puro din bondho; batch_id = eksathe deya date range
    public function up(): void
    {
        Schema::table('closed_dates', function (Blueprint $t) {
            $t->time('start_time')->nullable()->after('ground_id');
            $t->time('end_time')->nullable()->after('start_time');
            $t->string('batch_id', 36)->nullable()->after('end_time')->index();
            $t->index('closed_date', 'closed_dates_closed_date_index');
        });
        // ek din e ekadhik somoy bondho kora jabe, tai unique bad
        Schema::table('closed_dates', fn (Blueprint $t) => $t->dropUnique('closed_dates_date_ground_unique'));
    }

    public function down(): void
    {
        Schema::table('closed_dates', function (Blueprint $t) {
            $t->dropIndex('closed_dates_closed_date_index');
            $t->dropIndex(['batch_id']);
            $t->dropColumn(['start_time', 'end_time', 'batch_id']);
            $t->unique(['closed_date', 'ground_id'], 'closed_dates_date_ground_unique');
        });
    }
};
