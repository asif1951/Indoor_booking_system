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
}
