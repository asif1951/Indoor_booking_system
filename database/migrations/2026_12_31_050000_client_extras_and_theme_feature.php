<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Plan er baire extra feature + discount (ekjon client er jonno), ar "Own colors" feature. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $t) {
            $t->json('extra_features')->nullable();
            $t->string('discount_type', 10)->nullable();        // percent | fixed (protimash)
            $t->decimal('discount_value', 10, 2)->nullable();
        });

        // Age shobai rong bodlate parto, tai shob plan e chalu rakhi; super admin je plan theke chan bad diben
        $this->eachPlan(fn (array $f) => array_values(array_unique([...$f, 'theme'])));
    }

    public function down(): void
    {
        $this->eachPlan(fn (array $f) => array_values(array_diff($f, ['theme'])));
        Schema::table('tenants', fn (Blueprint $t) => $t->dropColumn(['extra_features', 'discount_type', 'discount_value']));
    }

    private function eachPlan(\Closure $change): void
    {
        foreach (DB::table('plans')->get(['id', 'features']) as $p) {
            DB::table('plans')->where('id', $p->id)->update(['features' => json_encode($change(json_decode($p->features ?: '[]', true) ?: []))]);
        }
    }
};
