<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Ground;
use App\Models\ManageSports;
use App\Models\RecurringSlot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BookingListTest extends TestCase
{
    use RefreshDatabase;

    private array $slots;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $ground = Ground::create(['name' => 'Ground A']);
        foreach ([10, 11] as $h) {
            $this->slots[] = RecurringSlot::create(['ground_id' => $ground->id, 'start_time' => "$h:00", 'end_time' => ($h + 1) . ':00', 'price' => 500, 'is_active' => true]);
        }
        $this->actingAs(User::factory()->create(['role' => 'admin']));
    }

    private function book(int $slot, string $date, ?string $trx, string $status = 'confirmed', ?int $sport = null): Booking
    {
        return Booking::create(['ground_id' => $this->slots[$slot]->ground_id, 'recurring_slot_id' => $this->slots[$slot]->id, 'sport_id' => $sport,
            'customer_name' => 'Rahim', 'customer_phone' => '01700000000', 'booking_date' => $date, 'price' => 500, 'paid_amount' => 200,
            'payment_method' => 'bkash', 'transaction_id' => $trx, 'booking_code' => 'BK-' . str_pad((string) ++$this->n, 10, '0', STR_PAD_LEFT), 'status' => $status]);
    }

    private function page(array $query = []): array
    {
        return $this->get(route('admin.bookings.index', $query))->assertOk()->viewData('page')['props'];
    }

    public function test_every_page_is_full_and_counts_are_per_booking(): void
    {
        for ($i = 1; $i <= 25; $i++) {
            $date = sprintf('2031-04-%02d', $i);
            $this->book(0, $date, "TRX$i");
            $this->book(1, $date, "TRX$i");
        }

        $one = $this->page();
        $two = $this->page(['page' => 2]);
        $this->assertSame([20, 5, 25], [count($one['bookings']['data']), count($two['bookings']['data']), $one['bookings']['total']]);
        $this->assertSame(['all' => 25, 'pending' => 0, 'confirmed' => 25, 'cancelled' => 0], $one['counts']);
        $ids = array_column([...$one['bookings']['data'], ...$two['bookings']['data']], 'id');
        $this->assertCount(25, array_unique($ids));

        $card = $one['bookings']['data'][0];
        $this->assertSame('2031-04-25', \Carbon\Carbon::parse($card['booking_date'])->timezone('Asia/Dhaka')->toDateString());
        $this->assertEquals([2, 1000, 400, 120], [$card['slot_count'], $card['group_price'], $card['group_paid'], $card['total_minutes']]);
        $this->assertStringStartsWith('10:00', $card['range_start']);
        $this->assertStringStartsWith('12:00', $card['range_end']);
    }

    public function test_status_filter_search_and_bookings_without_transaction(): void
    {
        $this->book(0, '2031-05-01', 'MIXED1', 'confirmed');
        $this->book(1, '2031-05-01', 'MIXED1', 'cancelled');
        $this->book(0, '2031-05-02', null, 'pending');
        $this->book(1, '2031-05-02', null, 'pending');

        $all = $this->page();
        $this->assertSame(['all' => 3, 'pending' => 2, 'confirmed' => 1, 'cancelled' => 1], $all['counts']);
        $this->assertCount(3, $all['bookings']['data']);
        foreach (['pending' => 2, 'confirmed' => 1, 'cancelled' => 1] as $status => $n) {
            $p = $this->page(['status' => $status]);
            $this->assertCount($n, $p['bookings']['data'], $status);
            $this->assertSame($n, $p['bookings']['total']);
            $this->assertSame([$status], array_values(array_unique(array_column($p['bookings']['data'], 'status'))));
        }
        $this->assertCount(1, $this->page(['search' => 'MIXED1'])['bookings']['data']);
        $this->assertCount(0, $this->page(['search' => 'nothing'])['bookings']['data']);
    }

    public function test_sport_names_come_in_one_query(): void
    {
        foreach (['Football', 'Badminton', 'Cricket'] as $i => $name) {
            $sport = ManageSports::create(['name' => $name, 'is_active' => true]);
            for ($d = 1; $d <= $i + 1; $d++) {
                $date = sprintf('2031-0%d-%02d', $i + 1, $d);
                $this->book(0, $date, "S$i$d", 'confirmed', $sport->id);
                $this->book(1, $date, "S$i$d", 'confirmed', $sport->id);
            }
        }
        DB::enableQueryLog();
        $counts = $this->page()['sportCounts'];
        $named = array_filter(DB::getQueryLog(), fn ($q) => preg_match('/^select .name., .id. from .manage_sports/', $q['query']) && str_contains($q['query'], ' in ('));

        $this->assertSame([['Cricket', 3], ['Badminton', 2], ['Football', 1]], array_map(fn ($s) => [$s['name'], $s['total']], $counts));
        $this->assertCount(1, $named);
    }

    public function test_old_admin_dashboard_link_opens_the_dashboard(): void
    {
        $this->get('/admin/dashboard')->assertRedirect(route('dashboard'));
        $this->actingAs(User::factory()->create(['role' => 'manager']))->get('/admin/dashboard')->assertRedirect(route('dashboard'));
    }
}
