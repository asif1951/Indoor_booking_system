<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ClosedDate;
use App\Models\Ground;
use App\Models\RecurringSlot;
use App\Models\User;
use App\Services\SlotHoldService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClosedDateTest extends TestCase
{
    use RefreshDatabase;

    private array $slots = [];

    protected function setUp(): void
    {
        parent::setUp();
        $ground = Ground::create(['name' => 'Ground A']);
        foreach ([['10:00', '11:00'], ['14:00', '15:00'], ['23:00', '00:00']] as $k => [$s, $e]) {
            $this->slots[$k] = RecurringSlot::create(['ground_id' => $ground->id, 'start_time' => $s, 'end_time' => $e, 'price' => 500, 'is_active' => true]);
        }
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function visible(string $date): array
    {
        return collect($this->getJson('/slots?date=' . $date)->json('slots'))->pluck('id')->all();
    }

    private function book(string $date, int $k)
    {
        return $this->post(route('booking.quick'), [
            'slot_id' => $this->slots[$k]->id, 'date' => $date, 'name' => 'A', 'phone' => '01700000000',
            'payment_method' => 'bkash', 'transaction_id' => 'TRX12345', 'amount' => 500,
        ]);
    }

    public function test_hours_close_only_the_overlapping_slots(): void
    {
        $this->actingAs($this->admin())->post(route('admin.closed-dates.store'), [
            'closed_date' => '2031-03-10', 'type' => 'hours', 'start_time' => '14:30', 'end_time' => '00:00',
        ])->assertSessionHasNoErrors();

        $this->assertSame([$this->slots[0]->id], $this->visible('2031-03-10'));
        $this->assertCount(3, $this->visible('2031-03-11'));

        $this->book('2031-03-10', 1)->assertSessionHasErrors('date');
        $this->assertFalse(app(SlotHoldService::class)->hold('2031-03-10', 'token-123456', [$this->slots[2]->id])['ok']);
        $this->actingAs($this->admin())->post(route('admin.book-slot.store'), [
            'slot_ids' => [$this->slots[1]->id], 'date' => '2031-03-10', 'name' => 'A', 'phone' => '01700000000', 'payment_method' => 'cash', 'amount' => 0,
        ])->assertSessionHasErrors('date');
        $this->assertSame(0, Booking::count());

        $this->book('2031-03-10', 0)->assertSessionHasNoErrors();
        $this->assertSame(1, Booking::count());
    }

    public function test_range_closes_every_day_and_can_be_removed_together(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.closed-dates.store'), ['closed_date' => '2031-03-10', 'to_date' => '2031-03-15'])
            ->assertSessionHasNoErrors();

        $this->assertSame(6, ClosedDate::count());
        $this->assertSame([], $this->visible('2031-03-15'));
        $this->assertCount(3, $this->visible('2031-03-16'));
        $this->book('2031-03-12', 0)->assertSessionHasErrors('date');

        $this->actingAs($admin)->post(route('admin.closed-dates.store'), ['closed_date' => '2031-03-12'])->assertSessionHasErrors('closed_date');
        $this->actingAs($admin)->get(route('admin.closed-dates.index'))
            ->assertInertia(fn ($p) => $p->where('closedDates.data.0.batch_size', 6)->where('closedDates.data.0.closed_date', '2031-03-15'));

        $this->actingAs($admin)->delete(route('admin.closed-dates.destroy', ['closedDate' => ClosedDate::first()->id, 'scope' => 'batch']));
        $this->assertSame(0, ClosedDate::count());
    }
}
