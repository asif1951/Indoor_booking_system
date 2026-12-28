<?php

namespace Tests\Feature;

use App\Models\ShopSale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShopPeriodTest extends TestCase
{
    use RefreshDatabase;

    private function sale(string $at, float $total): void
    {
        $sale = new ShopSale(['items' => [['id' => 1, 'name' => 'Water', 'price' => $total, 'cost' => 0, 'qty' => 1]], 'total' => $total, 'cost' => 5, 'paid' => $total]);
        $sale->created_at = $at;
        $sale->save();
    }

    public function test_period_filter_applies_to_cards_and_list(): void
    {
        $this->travelTo('2026-06-17 12:00:00'); // UTC
        $this->sale('2026-06-17 11:00:00', 20); // aj
        $this->sale('2026-06-02 11:00:00', 50); // ei mash
        $this->sale('2026-01-05 11:00:00', 80); // purono
        $admin = User::factory()->create(['role' => 'admin']);

        foreach (['today' => [1, 20], 'month' => [2, 70], 'all' => [3, 150]] as $range => [$count, $sold]) {
            $this->actingAs($admin)->get(route('admin.shop.index', ['tab' => 'sales', 'range' => $range]))
                ->assertInertia(fn ($p) => $p->where('stats.count', $count)->where('stats.sold', $sold)->where('list.total', $count));
        }

        $this->actingAs($admin)->get(route('admin.shop.index', ['tab' => 'sales', 'range' => 'custom', 'from' => '2026-01-31', 'to' => '2026-01-01']))
            ->assertInertia(fn ($p) => $p->where('stats.sold', 80)->where('list.total', 1));

        $this->actingAs(User::factory()->create(['role' => 'manager']))->get(route('admin.shop.index'))
            ->assertInertia(fn ($p) => $p->where('filters.range', 'today')->where('stats.profit', null));
    }

    public function test_due_count_drops_only_when_a_customer_is_fully_collected(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        // A er 2 ta sale (50 + 30), B er 1 ta (20)
        foreach ([['A', '01700000001', 50], ['A', '01700000001', 30], ['B', '01700000002', 20]] as [$name, $phone, $total]) {
            ShopSale::create(['items' => [['id' => 1, 'name' => 'Water', 'price' => 10, 'cost' => 0, 'qty' => $total / 10]], 'total' => $total, 'cost' => 0, 'paid' => 0,
                'payment_method' => 'due', 'customer_name' => $name, 'customer_phone' => $phone]);
        }
        $see = fn (array $q = []) => $this->actingAs($admin)->get(route('admin.shop.index', ['tab' => 'dues'] + $q))->assertOk();
        $collect = fn (float $amount) => $this->post(route('admin.shop.collect'), ['phone' => '01700000001', 'amount' => $amount, 'payment_method' => 'cash'])->assertSessionHasNoErrors();

        $see()->assertInertia(fn ($p) => $p->where('dueCount', 2)->where('due', 100)->where('list.total', 2)
            ->where('list.data.0.name', 'A')->where('list.data.0.due', 80)->where('list.data.0.items', 'Water × 8'));
        $see(['search' => 'B'])->assertInertia(fn ($p) => $p->where('dueCount', 2)->where('list.total', 1)->where('listTotal', 20));

        $collect(60);
        $see()->assertInertia(fn ($p) => $p->where('dueCount', 2)->where('due', 40));
        $collect(20);
        $see(['page' => 2])->assertInertia(fn ($p) => $p->where('dueCount', 1)->where('list.total', 1)->where('list.data.0.name', 'B'));
    }
}
