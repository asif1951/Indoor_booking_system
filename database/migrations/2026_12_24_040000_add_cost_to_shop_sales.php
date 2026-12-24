<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Profit = total - cost. Bikrir shomoyer kena dam sale e-i rakha hoy (pore dam bodlaleo hishab thik thake)
    public function up(): void
    {
        Schema::table('shop_sales', fn (Blueprint $t) => $t->decimal('cost', 12, 2)->default(0)->after('total'));

        // purono sale: ekhonkar kena dam dhore
        $costs = DB::table('products')->pluck('cost_price', 'id');
        foreach (DB::table('shop_sales')->orderBy('id')->get(['id', 'items']) as $sale) {
            $items = array_map(fn ($i) => $i + ['cost' => (float) ($costs[$i['id']] ?? 0)], json_decode($sale->items, true));
            DB::table('shop_sales')->where('id', $sale->id)->update([
                'items' => json_encode($items),
                'cost'  => array_sum(array_map(fn ($i) => $i['cost'] * $i['qty'], $items)),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('shop_sales', fn (Blueprint $t) => $t->dropColumn('cost'));
    }
};
