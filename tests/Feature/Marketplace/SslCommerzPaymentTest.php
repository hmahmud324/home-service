<?php

namespace Tests\Feature\Marketplace;

use App\Actions\Orders\OrderWorkflow;
use App\Exceptions\BookingException;
use App\Models\CustomerAddress;
use App\Models\Order;
use App\Models\OrderStatusLog;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\Provider;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\TimeSlot;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

class SslCommerzPaymentTest extends MarketplaceTestCase
{
    private User $customer;

    private User $admin;

    private ServiceArea $area;

    private TimeSlot $slot;

    private Service $service;

    private Provider $provider;

    private CustomerAddress $address;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'marketplace.provider_acceptance_required' => true,
            'sslcommerz.store_id' => 'sandbox-store',
            'sslcommerz.store_password' => 'sandbox-password',
            'sslcommerz.mode' => 'sandbox',
        ]);

        $this->customer = $this->makeUser('customer');
        $this->admin = $this->makeUser('admin');
        $this->area = $this->makeArea();
        $this->slot = $this->makeSlot();
        $this->service = $this->makeService('1000.00', '100.00');
        $this->provider = $this->makeProvider([$this->service->id], [$this->area->id]);
        $this->address = $this->makeAddress($this->customer, $this->area);
    }

    public function test_online_booking_creates_a_pending_payment_and_redirects_to_the_approved_gateway_host(): void
    {
        Http::fake([
            'https://sandbox.sslcommerz.com/gwprocess/v4/api.php' => Http::response([
                'status' => 'SUCCESS',
                'GatewayPageURL' => 'https://sandbox.sslcommerz.com/gwprocess/v4/gw.php?session=test',
                'sessionkey' => 'not-persisted',
            ]),
        ]);

        $response = $this->actingAs($this->customer)->post('/book', $this->onlineBookingPayload());
        $response->assertSessionHasNoErrors();
        $response->assertRedirect('https://sandbox.sslcommerz.com/gwprocess/v4/gw.php?session=test');

        $order = Order::query()->sole();
        $payment = Payment::query()->where('order_id', $order->id)->sole();
        $attempt = PaymentAttempt::query()->where('payment_id', $payment->id)->sole();

        $this->assertSame('sslcommerz', $order->payment_method);
        $this->assertSame('pending', $payment->status);
        $this->assertSame('pending', $attempt->status);
        $this->assertSame('1100.00', $attempt->amount);

        Http::assertSent(fn (Request $request) => $request->url() === 'https://sandbox.sslcommerz.com/gwprocess/v4/api.php'
            && $request['store_id'] === 'sandbox-store'
            && $request['store_passwd'] === 'sandbox-password'
            && $request['tran_id'] === $attempt->transaction_id
            && $request['total_amount'] === '1100.00'
            && $request['currency'] === 'BDT');
    }

    public function test_unconfigured_online_checkout_is_shown_as_unavailable_and_rejected_before_order_creation(): void
    {
        config([
            'sslcommerz.store_id' => null,
            'sslcommerz.store_password' => null,
        ]);

        $this->actingAs($this->customer)
            ->get('/book')
            ->assertInertia(fn ($page) => $page
                ->component('marketplace/customer/Checkout')
                ->where('onlinePaymentAvailable', false));

        $this->actingAs($this->customer)
            ->post('/book', $this->onlineBookingPayload())
            ->assertSessionHasErrors('payment_method');

        $this->assertSame(0, Order::query()->count());
    }

    public function test_success_callback_verifies_amount_currency_and_transaction_before_unlocking_assignment(): void
    {
        $attempt = $this->createOnlineAttempt();
        $this->fakeValidPaymentResponse($attempt);

        $this->post('/payments/sslcommerz/success', [
            'tran_id' => $attempt->transaction_id,
            'val_id' => 'validation-1',
        ])->assertRedirect(route('customer.orders.show', $attempt->payment->order->order_number))
            ->assertSessionHas('success', 'SSLCOMMERZ confirmed your payment.');

        $this->post('/payments/sslcommerz/success', [
            'tran_id' => $attempt->transaction_id,
            'val_id' => 'validation-1',
        ])->assertSessionHas('success');

        $this->assertSame('paid', $attempt->fresh()->status);
        $this->assertSame('paid', $attempt->payment->fresh()->status);
        $this->assertNotNull($attempt->payment->fresh()->paid_at);

        $order = $attempt->payment->order;
        app(OrderWorkflow::class)->assignProvider($order, $this->provider, $this->admin);
        $workflow = app(OrderWorkflow::class);
        $order = $workflow->acceptAssignment($order, $this->provider->user);
        $order = $workflow->startWork($order, $this->provider->user);
        $workflow->completeOrder($order, $this->provider->user);

        $this->assertSame(1, Payment::query()->where('order_id', $order->id)->count());
        $this->assertSame('completed', $order->fresh()->status->value);
        $this->assertSame('150.00', $this->provider->fresh()->wallet_balance);
        $this->assertSame(1, $this->provider->walletTransactions()->where('type', 'commission_due')->count());
    }

    public function test_a_mismatched_gateway_amount_does_not_mark_the_payment_paid(): void
    {
        $attempt = $this->createOnlineAttempt();
        Http::fake([
            'https://sandbox.sslcommerz.com/validator/api/validationserverAPI.php*' => Http::response([
                'status' => 'VALID',
                'tran_id' => $attempt->transaction_id,
                'val_id' => 'validation-bad',
                'amount' => '1099.00',
                'currency_type' => 'BDT',
                'bank_tran_id' => 'bank-1',
            ]),
        ]);

        $this->post('/payments/sslcommerz/success', [
            'tran_id' => $attempt->transaction_id,
            'val_id' => 'validation-bad',
        ])->assertRedirect(route('customer.orders.show', $attempt->payment->order->order_number))
            ->assertSessionHas('error');

        $this->assertSame('pending', $attempt->fresh()->status);
        $this->assertSame('pending', $attempt->payment->fresh()->status);
    }

    public function test_ipn_must_have_a_valid_signature_and_server_side_payment_validation(): void
    {
        $attempt = $this->createOnlineAttempt();
        $this->fakeValidPaymentResponse($attempt);
        $payload = $this->signedIpnPayload($attempt);

        $this->post('/payments/sslcommerz/ipn', [...$payload, 'verify_sign' => str_repeat('0', 32)])
            ->assertForbidden();
        $this->assertSame('pending', $attempt->payment->fresh()->status);

        $this->post('/payments/sslcommerz/ipn', $payload)->assertOk();
        $this->assertSame('paid', $attempt->payment->fresh()->status);
    }

    public function test_unpaid_online_booking_expires_through_order_workflow_and_releases_capacity(): void
    {
        $attempt = $this->createOnlineAttempt();
        $attempt->payment->order->forceFill(['created_at' => Carbon::now()->subMinutes(16)])->save();

        app(OrderWorkflow::class)->expireUnpaidOrder($attempt->payment->order);

        $order = $attempt->payment->order->fresh();
        $this->assertSame('cancelled', $order->status->value);
        $this->assertSame('expired', $attempt->fresh()->status);
        $this->assertDatabaseHas('order_status_logs', [
            'order_id' => $order->id,
            'new_status' => 'cancelled',
            'changed_by_user_id' => null,
            'reason' => 'Unpaid SSLCOMMERZ payment expired',
        ]);

        $other = $this->makeUser('customer');
        $otherAddress = $this->makeAddress($other, $this->area);
        $this->actingAs($other)->post('/book', $this->bookingPayload($this->service, $otherAddress, $this->slot))
            ->assertSessionHasNoErrors();
        $this->assertSame(2, Order::query()->count());
    }

    public function test_provider_assignment_is_rejected_until_online_payment_is_confirmed(): void
    {
        $attempt = $this->createOnlineAttempt();

        try {
            app(OrderWorkflow::class)->assignProvider($attempt->payment->order, $this->provider, $this->admin);
            $this->fail('An unpaid online order must not be assigned.');
        } catch (BookingException $exception) {
            $this->assertStringContainsString('payment must be confirmed', $exception->getMessage());
        }

        $this->assertSame('pending', $attempt->payment->order->fresh()->status->value);
        $this->assertSame(0, OrderStatusLog::query()->where('order_id', $attempt->payment->order_id)->where('new_status', 'assigned')->count());
    }

    private function onlineBookingPayload(): array
    {
        return $this->bookingPayload($this->service, $this->address, $this->slot, [
            'payment_method' => 'sslcommerz',
            'payment_phone' => '01712345678',
        ]);
    }

    private function createOnlineAttempt(): PaymentAttempt
    {
        Http::fake([
            'https://sandbox.sslcommerz.com/gwprocess/v4/api.php' => Http::response([
                'status' => 'SUCCESS',
                'GatewayPageURL' => 'https://sandbox.sslcommerz.com/gwprocess/v4/gw.php?session=test',
            ]),
        ]);

        $this->actingAs($this->customer)->post('/book', $this->onlineBookingPayload())
            ->assertSessionHasNoErrors()
            ->assertRedirect('https://sandbox.sslcommerz.com/gwprocess/v4/gw.php?session=test');

        return PaymentAttempt::query()->with('payment.order')->sole();
    }

    private function fakeValidPaymentResponse(PaymentAttempt $attempt): void
    {
        Http::fake([
            'https://sandbox.sslcommerz.com/validator/api/validationserverAPI.php*' => Http::response([
                'status' => 'VALID',
                'tran_id' => $attempt->transaction_id,
                'val_id' => 'validation-1',
                'amount' => $attempt->amount,
                'currency_type' => 'BDT',
                'bank_tran_id' => 'bank-1',
            ]),
        ]);
    }

    /** @return array<string, string> */
    private function signedIpnPayload(PaymentAttempt $attempt): array
    {
        $payload = [
            'tran_id' => $attempt->transaction_id,
            'val_id' => 'validation-1',
            'amount' => (string) $attempt->amount,
            'currency' => $attempt->currency,
            'bank_tran_id' => 'bank-1',
        ];
        $payload['verify_key'] = implode(',', array_keys($payload));
        $values = $payload;
        unset($values['verify_key']);
        $values['store_passwd'] = md5('sandbox-password');
        ksort($values, SORT_STRING);
        $payload['verify_sign'] = md5(implode('&', array_map(
            fn (string $key, string $value): string => "{$key}={$value}",
            array_keys($values),
            array_values($values),
        )));

        return $payload;
    }
}
