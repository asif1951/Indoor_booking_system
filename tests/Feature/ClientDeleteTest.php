<?php

namespace Tests\Feature;

use App\Models\{Booking, ExpenseCategory, Expense, Ground, ManageSports, RecurringSlot, ShopSale, SuperAdmin, Tenant, TenantPayment};
use App\Services\SmsStats;
use App\Services\TenantEraser;
use App\Services\TenantProvisioner;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ClientDeleteTest extends TestCase
{
    use RefreshDatabase;

    private function client(string $slug): Tenant
    {
        $t = TenantProvisioner::create(['name' => ucfirst($slug), 'slug' => $slug, 'domain' => null, 'plan_id' => 2,
            'owner_name' => 'Owner', 'owner_email' => 'o@example.com', 'owner_phone' => '01711111111'], 'Password123');
        Tenancy::run($t, function () use ($t) {
            $g = Ground::firstOrFail();
            $sport = ManageSports::create(['name' => 'Football', 'ground_id' => $g->id, 'is_active' => true]);
            $slot = RecurringSlot::create(['ground_id' => $g->id, 'sport_id' => $sport->id, 'start_time' => '17:00:00', 'end_time' => '18:00:00', 'price' => 1000, 'is_active' => true]);
            $b = Booking::create(['ground_id' => $g->id, 'sport_id' => $sport->id, 'customer_name' => 'Karim', 'customer_phone' => '01811111111', 'recurring_slot_id' => $slot->id,
                'booking_date' => now()->addDay()->toDateString(), 'price' => 1000, 'paid_amount' => 500, 'booking_code' => 'BK-' . strtoupper(\Str::random(10)), 'status' => 'confirmed', 'payment_method' => 'cash']);
            DB::table('booking_payment_edits')->insert(['booking_id' => $b->id, 'edited_by' => 'x', 'old_discount' => 0, 'old_paid' => 0, 'new_discount' => 0, 'new_paid' => 1, 'created_at' => now(), 'updated_at' => now()]);
            ShopSale::create(['items' => [['id' => 1, 'name' => 'Water', 'price' => 20, 'cost' => 0, 'qty' => 1]], 'total' => 20, 'cost' => 0, 'paid' => 20, 'payment_method' => 'cash']);
            Expense::create(['expense_category_id' => ExpenseCategory::first()->id, 'title' => 'Bill', 'amount' => 5, 'expense_date' => now()->toDateString()]);
            Storage::disk('public')->put(Tenancy::dir('gallery') . '/a.webp', 'x');
            SmsStats::record($t->id, true);
        });
        TenantPayment::create(['tenant_id' => $t->id, 'plan_id' => 2, 'amount' => 2500, 'months' => 1, 'note' => 'private']);
        $t->changeSlug($slug . '-new');

        return $t;
    }

    private function rows(int $id): array
    {
        // test e shob request ek process e, tai visitor counter (afterResponse) abar chole; tulona theke bad
        return collect(TenantEraser::TABLES)->diff(['visitor_days'])->mapWithKeys(fn ($t) => [$t => DB::table($t)->where('tenant_id', $id)->count()])->all();
    }

    public function test_every_client_table_is_covered(): void
    {
        $tables = array_filter(Schema::getTableListing(schemaQualified: false), fn ($t) => Schema::hasColumn($t, 'tenant_id'));
        $this->assertEqualsCanonicalizing($tables, [...TenantEraser::TABLES, ...TenantEraser::KEPT]);
    }

    public function test_delete_needs_name_and_password_and_leaves_others_alone(): void
    {
        Storage::fake('public');
        $this->actingAs(SuperAdmin::create(['name' => 'S', 'email' => 's@example.com', 'password' => 'Password123']), 'super');
        $a = $this->client('alpha');
        $b = $this->client('beta');
        Storage::disk('public')->put('gallery/main.webp', 'x');
        $before = $this->rows($b->id);
        $main = $this->rows(1);
        $url = "http://localhost/super-admin/clients/{$a->id}";
        $this->get('http://alpha-new.localhost/')->assertOk();

        $this->delete($url, ['confirm_name' => 'Alph', 'current_password' => 'Password123'])->assertSessionHasErrors('confirm_name');
        $this->delete($url, ['confirm_name' => 'Alpha', 'current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->assertNotNull(Tenant::find($a->id));

        $this->delete($url, ['confirm_name' => 'Alpha', 'current_password' => 'Password123'])->assertRedirect('http://localhost/super-admin/clients')->assertSessionHas('success');
        $this->assertNull(Tenant::find($a->id));
        $this->assertSame(0, array_sum($this->rows($a->id)));
        $this->assertSame(0, DB::table('visitor_days')->where('tenant_id', $a->id)->count());
        $this->get('http://alpha-new.localhost/')->assertNotFound();
        $this->get('http://alpha.localhost/')->assertNotFound();
        Storage::disk('public')->assertMissing("t{$a->id}/gallery/a.webp");

        // onno client, main site ar nijer ayer hishab thik ache
        $this->assertSame($before, $this->rows($b->id));
        $this->assertSame($main, $this->rows(1));
        $this->assertSame([1, 1], [DB::table('booking_payment_edits')->count(), Booking::withoutGlobalScopes()->count()]);
        Storage::disk('public')->assertExists(["t{$b->id}/gallery/a.webp", 'gallery/main.webp']);
        $this->get('http://beta-new.localhost/')->assertOk();
        $this->assertSame(5000.0, (float) TenantPayment::sum('amount'));
        $this->assertNull(TenantPayment::where('tenant_id', $a->id)->value('note'));
        $this->assertSame(2, SmsStats::overview(0)['day']['sent']);

        $this->delete('http://localhost/super-admin/clients/1', ['confirm_name' => 'x', 'current_password' => 'Password123'])->assertStatus(422);
    }
}
