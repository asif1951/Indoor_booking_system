<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Customer;
use App\Models\Ground;
use App\Models\Offer;
use App\Models\RecurringSlot;
use App\Models\SmsSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OfferCustomerTest extends TestCase
{
    use RefreshDatabase;

    private function slot(string $start = '18:00', string $end = '19:00', ?Ground $ground = null, bool $active = true): RecurringSlot
    {
        $ground ??= Ground::create(['name' => 'Ground A']);

        return RecurringSlot::create(['ground_id' => $ground->id, 'start_time' => $start, 'end_time' => $end, 'price' => 600, 'is_active' => $active]);
    }

    private function offer(array $extra = []): Offer
    {
        return Offer::create($extra + ['percent' => 50, 'start_date' => '2031-04-28', 'end_date' => '2031-04-28', 'start_time' => '18:00', 'end_time' => '00:00']);
    }

    private function book(RecurringSlot $slot, string $date, array $extra = [])
    {
        return $this->actingAs(User::factory()->create(['role' => 'admin']))->post(route('admin.book-slot.store'), $extra + [
            'slot_ids' => [$slot->id], 'date' => $date, 'name' => 'Rahim', 'phone' => '01711111111', 'payment_method' => 'cash', 'amount' => 0,
        ]);
    }

    public function test_offer_price_is_shown_and_saved_only_inside_its_date_and_hours(): void
    {
        $slot = $this->slot();
        $this->slot('10:00', '11:00', $slot->ground);
        $this->offer();

        $slots = collect($this->getJson('/slots?date=2031-04-28')->json('slots'))->keyBy('start_time');
        $this->assertEquals([300, 600, 50], [$slots['18:00']['price'], $slots['18:00']['old_price'], $slots['18:00']['offer_percent']]);
        $this->assertEquals([600, null], [$slots['10:00']['price'], $slots['10:00']['old_price']]);
        $this->assertEquals(600, $this->getJson('/slots?date=2031-04-29')->json('slots.1.price'));
        $this->get('/?date=2031-04-28')->assertOk();

        $this->book($slot, '2031-04-28')->assertSessionHasNoErrors();
        $b = Booking::firstOrFail();
        $this->assertEquals([300, 300, 300], [(float) $b->price, (float) $b->discount_amount, (float) $b->due_amount]);
        $this->get('/voucher/' . $b->booking_code)->assertOk()->assertSee('Partially paid');
    }

    public function test_offer_of_another_ground_does_not_apply(): void
    {
        $slot = $this->slot();
        $this->offer(['ground_id' => Ground::create(['name' => 'Ground B'])->id]);

        $this->assertEquals(600, $this->getJson('/slots?date=2031-04-28')->json('slots.0.price'));
    }

    public function test_customer_number_is_saved_once(): void
    {
        $slot = $this->slot();
        $this->book($slot, '2031-04-01');
        $this->book($slot, '2031-04-02', ['name' => 'Rahim Uddin']);

        $this->assertSame([['01711111111', 'Rahim Uddin']], Customer::get()->map(fn ($c) => [$c->phone, $c->name])->all());
    }

    public function test_offer_sms_goes_to_every_customer(): void
    {
        Http::fake(['*' => Http::response('{"response_code":202}')]);
        SmsSetting::create(['enabled' => false, 'provider' => 'custom', 'method' => 'GET', 'url' => 'http://sms.test/?n={number}&m={message}']);
        foreach (range(1, 7) as $i) {
            Customer::create(['phone' => '0171111111' . $i, 'name' => 'C' . $i]);
        }
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $first = $this->postJson(route('admin.customers.sms'), ['message' => '50% OFF', 'after_id' => 0])->assertOk()->json();
        $this->assertSame([5, false], [$first['sent'], $first['done']]);
        $second = $this->postJson(route('admin.customers.sms'), ['message' => '50% OFF', 'after_id' => $first['next']])->json();
        $this->assertSame([2, true], [$second['sent'], $second['done']]);
        Http::assertSentCount(7);

        $offer = $this->offer();
        $this->get('/admin/customers?offer=' . $offer->id . '&search=C1')->assertOk()->assertSee('Date: 28 Apr');
        $this->get('/admin/offers')->assertOk();
        $this->get('/admin/customers?per_page=10&sort=name&ground=1&from=2031-01-01')->assertOk()
            ->assertInertia(fn ($p) => $p->where('customers.total', 0)->where('filters.per_page', 10));
        foreach (['customers', 'dues', 'discounts'] as $type) {
            $this->get('/admin/reports/' . $type . '?from=2031-04-01&to=2031-04-30')->assertOk();
        }
    }

    public function test_offers_and_customers_are_admin_only(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'manager']));
        $this->get('/admin/offers')->assertForbidden();
        $this->get('/admin/customers')->assertForbidden();
    }

    public function test_booked_midnight_slot_is_reported_for_multi_day(): void
    {
        $slot = $this->slot('23:00', '00:00');
        $this->book($slot, '2031-04-29');

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->getJson('/admin/book-slot/check?slot_ids[]=' . $slot->id . '&date=2031-04-28&days=3')
            ->assertJsonPath('days.1.reason', 'booked')->assertJsonPath('days.0.ok', true);

        $this->book($slot, '2031-04-28', ['days' => 3])->assertSessionHasNoErrors();
        $this->assertSame(3, Booking::count());
    }

    public function test_cancelled_booking_cannot_be_confirmed_over_an_overlapping_one(): void
    {
        $old = $this->slot('17:00', '18:00', null, false);
        $new = $this->slot('17:30', '18:30', $old->ground);
        $this->book($new, '2031-04-01');
        $cancelled = Booking::create(['ground_id' => $old->ground_id, 'recurring_slot_id' => $old->id, 'booking_date' => '2031-04-01',
            'customer_name' => 'Karim', 'customer_phone' => '01722222222', 'price' => 600, 'status' => 'cancelled', 'booking_code' => 'BK-OLD0000000']);

        $this->patch(route('admin.bookings.status', $cancelled), ['status' => 'confirmed'])->assertSessionHasErrors('status');
        $this->assertSame('cancelled', $cancelled->fresh()->status);
    }
}
