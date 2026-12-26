<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Ground;
use App\Models\RecurringSlot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DueAdjustTest extends TestCase
{
    use RefreshDatabase;

    private function booking(): Booking
    {
        $ground = Ground::create(['name' => 'Ground A']);
        $slot = RecurringSlot::create(['ground_id' => $ground->id, 'start_time' => '10:00', 'end_time' => '11:00', 'price' => 600]);

        return Booking::create([
            'ground_id' => $ground->id, 'recurring_slot_id' => $slot->id, 'customer_name' => 'A', 'customer_phone' => '01700000000',
            'booking_date' => '2031-01-01', 'price' => 600, 'paid_amount' => 600, 'booking_code' => 'BK-ADJUST0001', 'status' => 'confirmed',
        ]);
    }

    public function test_admin_can_correct_a_collected_payment(): void
    {
        $booking = $this->booking();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->put(route('admin.dues.adjust', $booking), ['discount' => 100, 'paid' => 500])
            ->assertSessionHasNoErrors();
        $booking->refresh();
        $this->assertEquals([500, 100, 500, 0], [(float) $booking->price, (float) $booking->discount_amount, (float) $booking->paid_amount, (float) $booking->due_amount]);

        // discount tule nile ashol dam ferot ashe
        $this->actingAs($admin)->put(route('admin.dues.adjust', $booking), ['discount' => 0, 'paid' => 400]);
        $booking->refresh();
        $this->assertEquals([600, 0, 400, 200], [(float) $booking->price, (float) $booking->discount_amount, (float) $booking->paid_amount, (float) $booking->due_amount]);

        $this->assertSame(2, DB::table('booking_payment_edits')->count());
    }

    public function test_overpayment_is_rejected_and_manager_is_blocked(): void
    {
        $booking = $this->booking();

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->put(route('admin.dues.adjust', $booking), ['discount' => 100, 'paid' => 600])
            ->assertSessionHasErrors('paid');

        $this->actingAs(User::factory()->create(['role' => 'manager']))
            ->put(route('admin.dues.adjust', $booking), ['discount' => 600, 'paid' => 0])
            ->assertForbidden();

        $this->assertEquals(600, (float) $booking->refresh()->paid_amount);
    }
}
