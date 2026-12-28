<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardShopTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // dashboard MySQL er function use kore, test sqlite e chole
        $pdo = DB::connection()->getPdo();
        $pdo->sqliteCreateFunction('DATE_FORMAT', fn ($d, $f) => date(str_replace('%', '', $f), strtotime($d)));
        $pdo->sqliteCreateFunction('CONCAT_WS', fn ($s, ...$p) => implode($s, $p));
    }

    public function test_shop_numbers_add_up_and_follow_the_period(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $ids = [];
        foreach ([10, 20, 30, 40, 50, 60, 70] as $i => $price) {
            $ids[] = Product::create(['name' => 'P' . $i, 'price' => $price, 'cost_price' => 5, 'stock' => 6])->id;
        }
        $sell = fn (array $items, array $extra) => $this->actingAs($admin)->post(route('admin.shop.sell'), ['items' => $items] + $extra)->assertSessionHasNoErrors();

        // 280 - 28 = 252 cash, protita 1 ta
        $sell(array_map(fn ($id) => ['id' => $id, 'qty' => 1], $ids), ['payment_method' => 'cash', 'discount' => 28]);
        // 140 due, 40 dewa
        $sell([['id' => $ids[6], 'qty' => 2]], ['payment_method' => 'due', 'paid' => 40, 'customer_name' => 'A', 'customer_phone' => '01700000000']);

        $this->get(route('dashboard', ['range' => 'today']))->assertOk()->assertInertia(fn ($p) => $p
            ->where('shop.stats.sold', 392)->where('shop.stats.received', 292)->where('shop.stats.due', 100)->where('shop.stats.profit', 347)
            ->where('shop.products.qty', 9)->has('shop.products.items', 6)
            ->where('shop.products.items.0.amount', 203)->where('shop.products.items.5.name', 'Other (2)')
            ->where('shop.products.items', fn ($i) => abs($i->sum('amount') - 392) < 0.05)
            ->where('shop.payments', fn ($i) => $i->pluck('amount', 'key')->map(fn ($v) => (float) $v)->all() == ['cash' => 252, 'bkash' => 0, 'nagad' => 0, 'collected' => 40, 'due' => 100])
            ->where('shop.lowCount', 7)->where('shop.low.0.stock', 3));

        $this->get(route('dashboard', ['range' => 'custom', 'from' => '2020-01-01', 'to' => '2020-01-02']))
            ->assertInertia(fn ($p) => $p->where('shop.stats.sold', 0)->has('shop.products.items', 0));

        $this->actingAs(User::factory()->create(['role' => 'manager']))->get(route('dashboard'))
            ->assertInertia(fn ($p) => $p->where('shop.stats.profit', null)->where('shop.stats.sold', 392));
    }
}
