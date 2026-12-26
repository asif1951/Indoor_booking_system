<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Ground;
use App\Models\RecurringSlot;
use App\Models\SmsSetting;
use App\Models\User;
use App\Services\SmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FreeBookingTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $extra = []): array
    {
        $ground = Ground::create(['name' => 'Ground A']);
        $slot = RecurringSlot::create(['ground_id' => $ground->id, 'start_time' => '10:00', 'end_time' => '11:00', 'price' => 600, 'is_active' => true]);

        return $extra + [
            'slot_ids' => [$slot->id], 'date' => '2031-04-01', 'name' => 'Guest', 'phone' => '01700000000',
            'payment_method' => 'free', 'amount' => 500, 'free_reason' => 'Owner guest',
        ];
    }

    public function test_admin_free_booking_counts_no_money(): void
    {
        Http::fake(['*' => Http::response('{"response_code":202}')]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post(route('admin.book-slot.store'), $this->payload())->assertSessionHasNoErrors();

        $b = Booking::firstOrFail();
        $this->assertEquals([0, 0, 0], [(float) $b->price, (float) $b->paid_amount, (float) $b->due_amount]);
        $this->assertSame(['free', 'Owner guest', $admin->name, 'confirmed'], [$b->payment_method, $b->free_reason, $b->free_by, $b->status]);

        // report e Free filter diye pawa jay
        $this->actingAs($admin)->get('/admin/reports/bookings?from=2031-03-01&to=2031-04-30&payment_method=free')->assertOk()->assertSee($b->booking_code);

        SmsSetting::create(['enabled' => true, 'provider' => 'custom', 'method' => 'GET', 'url' => 'http://sms.test/?n={number}&m={message}', 'template' => SmsSetting::DEFAULT_TEMPLATE]);
        SmsService::bookingConfirmed([$b->id]);
        $message = DB::table('sms_logs')->value('message');
        $this->assertStringContainsString('Free booking', $message);
        $this->assertStringNotContainsString('Paid:', $message);
    }

    public function test_manager_cannot_give_a_free_booking(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'manager']))
            ->post(route('admin.book-slot.store'), $this->payload())
            ->assertSessionHasErrors('payment_method');
        $this->assertSame(0, Booking::count());
    }
}
