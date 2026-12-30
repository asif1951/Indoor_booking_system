<?php

use App\Services\SmsStats;
use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_counts', function (Blueprint $t) {
            $t->unsignedBigInteger('tenant_id');   // 0 = shob client mile
            $t->char('period', 1);                 // d / w / m / y
            $t->date('starts_on');
            $t->unsignedInteger('sent')->default(0);
            $t->unsignedInteger('failed')->default(0);
            $t->primary(['tenant_id', 'period', 'starts_on']);
            $t->index(['period', 'starts_on', 'sent']);
        });

        // ager pathano SMS gulo o hishabe ani
        $rows = [];
        foreach (DB::table('sms_logs')->whereNotNull('created_at')->selectRaw('tenant_id, DATE(created_at) d, status, COUNT(*) c')->groupBy('tenant_id', 'd', 'status')->get() as $r) {
            foreach (SmsStats::PERIODS as $period => $code) {
                $start = SmsStats::start($period, Carbon::parse($r->d))->toDateString();
                foreach ([(int) $r->tenant_id, 0] as $id) {
                    $k = "$id|$code|$start";
                    $rows[$k] ??= ['tenant_id' => $id, 'period' => $code, 'starts_on' => $start, 'sent' => 0, 'failed' => 0];
                    $rows[$k][$r->status === 'sent' ? 'sent' : 'failed'] += (int) $r->c;
                }
            }
        }
        foreach (array_chunk(array_values($rows), 500) as $chunk) {
            DB::table('sms_counts')->insert($chunk);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_counts');
    }
};
