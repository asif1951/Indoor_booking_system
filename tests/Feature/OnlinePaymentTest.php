<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\GatewayPayment;
use App\Models\Ground;
use App\Models\PaymentGateway;
use App\Models\RecurringSlot;
use App\Models\User;
use App\Services\OnlinePaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OnlinePaymentTest extends TestCase
{
    use RefreshDatabase;

    private RecurringSlot $slot;
    private string $status = 'Completed';

    protected function setUp(): void
    {
        parent::setUp();
        $ground = Ground::create(['name' => 'Ground A']);
        $this->slot = RecurringSlot::create(['ground_id' => $ground->id, 'start_time' => '10:00', 'end_time' => '11:00', 'price' => 600, 'is_active' => true]);
        PaymentGateway::create(['gateway' => 'bkash', 'enabled' => true, 'sandbox' => true, 'credentials' => ['app_key' => 'k', 'app_secret' => 's', 'username' => 'u', 'password' => 'p']]);

        Http::fake(function ($request) {
            $url = $request->url();
            if (str_ends_with($url, '/auth/grant-token')) {
                return Http::response(['id_token' => 'tok']);
            }
            if (str_ends_with($url, '/payment/create')) {
                return Http::response(['paymentId' => 'P' . GatewayPayment::latest('id')->value('id'), 'bkashURL' => 'https://pay.example/P1']);
            }
            $p = GatewayPayment::where('gateway_ref', $request['paymentId'])->firstOrFail();

            return Http::response(['paymentId' => $p->gateway_ref, 'transactionStatus' => $this->status, 'trxId' => 'TRX' . $p->id, 'amount' => '600.00', 'merchantInvoiceNumber' => $p->order_id]);
        });
    }

    private function start(string $date = '2031-05-01'): GatewayPayment
    {
        $this->postJson(route('pay.start'), [
            'slot_id' => $this->slot->id, 'slot_ids' => [$this->slot->id], 'date' => $date,
            'name' => 'A', 'phone' => '01700000000', 'payment_method' => 'bkash', 'amount' => 600,
        ])->assertOk()->assertJson(['url' => 'https://pay.example/P1']);

        return GatewayPayment::latest('id')->firstOrFail();
    }

    private function back(GatewayPayment $p, string $status)
    {
        return $this->get(route('pay.callback', ['bkash', $p->token]) . "?paymentID=P1&status={$status}");
    }

    public function test_paid_booking_confirms_itself_once(): void
    {
        $p = $this->start();
        $this->assertSame(['pending', 0.0], [Booking::first()->status, (float) Booking::first()->paid_amount]);

        $this->back($p, 'success')->assertRedirect(route('voucher.show', $p->voucher_code));
        $this->back($p, 'success')->assertRedirect();

        $b = Booking::firstOrFail();
        $this->assertSame(['confirmed', 600.0, 'TRX' . $p->id], [$b->status, (float) $b->paid_amount, $b->transaction_id]);
        $this->assertSame(1, Booking::count());
    }

    public function test_cancelled_or_faked_success_books_nothing(): void
    {
        $this->status = 'Initiated';
        $this->back($this->start(), 'cancel')->assertOk()->assertSee('Payment not completed');
        $this->back($this->start('2031-05-02'), 'success')->assertOk()->assertSee('Payment not completed');

        $this->assertSame(0, Booking::whereIn('status', ['pending', 'confirmed'])->count());
    }

    public function test_abandoned_payment_frees_the_slot_and_late_money_is_flagged_if_taken(): void
    {
        $this->status = 'Initiated';
        $first = $this->start();
        $this->travel(20)->minutes();
        app(OnlinePaymentService::class)->expireOld();
        $this->assertSame('cancelled', Booking::first()->status);

        $this->start(); // onno keu slot ta nilo
        $this->status = 'Completed';
        GatewayPayment::latest('id')->first()->update(['created_at' => now()]);
        app(OnlinePaymentService::class)->settle($first, false);

        $this->assertSame('paid_unbooked', $first->refresh()->status);
    }

    public function test_manual_trx_is_refused_and_only_admin_sees_no_secret(): void
    {
        $this->post(route('booking.quick'), [
            'slot_id' => $this->slot->id, 'date' => '2031-05-01', 'name' => 'A', 'phone' => '01700000000',
            'payment_method' => 'bkash', 'transaction_id' => 'FAKE12345', 'amount' => 600,
        ])->assertSessionHasErrors('payment_method');

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get(route('admin.settings.index'))->assertOk()->assertDontSee('app_secret":"s', false);
        $this->actingAs($admin)->put(route('admin.payment-gateways.update', 'bkash'), ['enabled' => true, 'sandbox' => false])
            ->assertSessionHasErrors('base_url');
        $this->actingAs(User::factory()->create(['role' => 'manager']))
            ->put(route('admin.payment-gateways.update', 'bkash'), ['enabled' => false, 'sandbox' => true])->assertForbidden();
    }

    public function test_nagad_flow_with_real_signing(): void
    {
        $opts = ['private_key_bits' => 2048];
        foreach (['D:/xampp/apache/conf/openssl.cnf', 'E:/xampp/apache/conf/openssl.cnf', 'E:/xampp/php/extras/ssl/openssl.cnf'] as $cnf) {
            if (is_file($cnf)) { $opts['config'] = $cnf; break; }
        }
        $make = function () use ($opts) {
            $key = openssl_pkey_new($opts);
            openssl_pkey_export($key, $private, null, $opts);

            return [$private, openssl_pkey_get_details($key)['key']];
        };
        [$mine, $minePub] = $make();
        [$nagad, $nagadPub] = $make();
        PaymentGateway::create(['gateway' => 'nagad', 'enabled' => true, 'sandbox' => true, 'credentials' => ['merchant_id' => 'M1', 'merchant_number' => '01700000000', 'private_key' => $mine, 'public_key' => $nagadPub]]);

        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(function ($request) use ($minePub, $nagad) {
            $url = $request->url();
            if (str_contains($url, '/check-out/initialize/')) {
                openssl_private_decrypt(base64_decode($request['sensitiveData']), $plain, $nagad);
                $this->assertSame('M1', json_decode($plain, true)['merchantId']);
                openssl_public_encrypt(json_encode(['paymentReferenceId' => 'R1', 'challenge' => 'c']), $sealed, $minePub);

                return Http::response(['sensitiveData' => base64_encode($sealed)]);
            }
            if (str_contains($url, '/check-out/complete/')) {
                return Http::response(['status' => 'Success', 'callBackUrl' => 'https://pay.example/N']);
            }
            $p = GatewayPayment::latest('id')->first();

            return Http::response(['status' => 'Success', 'merchantId' => 'M1', 'orderId' => $p->order_id, 'amount' => '600.00', 'issuerPaymentRefNo' => 'NG123456']);
        });

        $this->postJson(route('pay.start'), [
            'slot_id' => $this->slot->id, 'slot_ids' => [$this->slot->id], 'date' => '2031-05-01',
            'name' => 'A', 'phone' => '01700000000', 'payment_method' => 'nagad', 'amount' => 600,
        ])->assertOk()->assertJson(['url' => 'https://pay.example/N']);
        $p = GatewayPayment::firstOrFail();
        $this->get(route('pay.callback', ['nagad', $p->token]) . '?status=Success')->assertRedirect();
        $this->assertSame('confirmed', Booking::first()->status);
    }
}
