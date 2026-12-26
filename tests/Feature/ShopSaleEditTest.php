<?php

namespace Tests\Feature;

use App\Models\Income;
use App\Models\Product;
use App\Models\ShopSale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShopSaleEditTest extends TestCase
{
    use RefreshDatabase;

    public function test_edit_keeps_stock_and_income_in_step(): void
    {
        $water = Product::create(['name' => 'Water', 'price' => 20, 'cost_price' => 10, 'stock' => 10]);
        $cola = Product::create(['name' => 'Cola', 'price' => 50, 'cost_price' => 30, 'stock' => 5]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post(route('admin.shop.sell'), ['items' => [['id' => $water->id, 'qty' => 3]], 'payment_method' => 'cash']);
        $sale = ShopSale::firstOrFail();

        // vul: 3 ta paani er jaygay 2 ta cola, 10 taka discount
        $this->actingAs($admin)->put(route('admin.shop.sales.update', $sale), [
            'items' => [['id' => $water->id, 'qty' => 0], ['id' => $cola->id, 'qty' => 2]], 'discount' => 10, 'payment_method' => 'cash',
        ])->assertSessionHasNoErrors();

        $sale->refresh();
        $this->assertEquals([90, 90, 60], [$sale->total, $sale->paid, $sale->cost]);
        $this->assertEquals([10, 3], [$water->refresh()->stock, $cola->refresh()->stock]);
        $this->assertEquals(90, (float) Income::where('shop_sale_id', $sale->id)->sum('amount'));

        $this->actingAs($admin)->get(route('admin.shop.index', ['tab' => 'sales']))->assertOk()
            ->assertInertia(fn ($page) => $page->where('list.data.0.edited.by', $admin->name)->where('list.data.0.lines.0.qty', 2));

        // due te bodlano: income kome ashe
        $this->actingAs($admin)->put(route('admin.shop.sales.update', $sale), [
            'items' => [['id' => $cola->id, 'qty' => 2]], 'discount' => 0, 'payment_method' => 'due', 'paid' => 40,
            'customer_name' => 'A', 'customer_phone' => '01700000000',
        ])->assertSessionHasNoErrors();
        $this->assertEquals(40, (float) Income::where('shop_sale_id', $sale->id)->sum('amount'));
    }

    public function test_stock_limit_and_manager_are_blocked(): void
    {
        $water = Product::create(['name' => 'Water', 'price' => 20, 'stock' => 3]);
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post(route('admin.shop.sell'), ['items' => [['id' => $water->id, 'qty' => 2]], 'payment_method' => 'cash']);
        $sale = ShopSale::firstOrFail();
        $payload = ['items' => [['id' => $water->id, 'qty' => 9]], 'discount' => 0, 'payment_method' => 'cash'];

        $this->actingAs($admin)->put(route('admin.shop.sales.update', $sale), $payload)->assertSessionHasErrors('items');
        $this->actingAs(User::factory()->create(['role' => 'manager']))->put(route('admin.shop.sales.update', $sale), $payload)->assertForbidden();
        $this->assertEquals(1, $water->refresh()->stock);
    }
}
