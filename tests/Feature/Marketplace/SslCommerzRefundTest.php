<?php

namespace Tests\Feature\Marketplace;

use App\Actions\Orders\OrderWorkflow;
use App\Enums\DisputeStatus;
use App\Models\CustomerAddress;
use App\Models\Dispute;
use App\Models\GatewayRefundAttempt;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\PaymentRefund;
use App\Models\Provider;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\TimeSlot;
use App\Models\User;
use App\Services\DisputeWorkflow;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SslCommerzRefundTest extends MarketplaceTestCase
{
    private User $admin;

    private User $customer;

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

        $this->admin = $this->makeUser('admin');
        $this->customer = $this->makeUser('customer');
        $this->area = $this->makeArea();
        $this->slot = $this->makeSlot();
        $this->service = $this->makeService('1000.00', '100.00');
        $this->provider = $this->makeProvider([$this->service->id], [$this->area->id]);
        $this->address = $this->makeAddress($this->customer, $this->area);
    }

    public function test_online_refund_is_not_ledgered_until_the_gateway_confirms_it(): void
    {
        $attempt = $this->createCompletedOnlineOrder();
        $this->resolveDispute($attempt->payment->order->fresh());
        Http::fake([
            'https://sandbox.sslcommerz.com/validator/api/merchantTransIDvalidationAPI.php*' => Http::sequence()
                ->push(['status' => 'success', 'refund_ref_id' => 'refund-reference-1'])
                ->push(['status' => 'processing', 'refund_ref_id' => 'refund-reference-1'])
                ->push(['status' => 'refunded', 'refund_ref_id' => 'refund-reference-1', 'bank_tran_id' => 'bank-refund-test']),
        ]);
        $key = (string) Str::uuid();
        $url = "/admin/orders/{$attempt->payment->order->order_number}/refunds";
        $payload = [
            'payment_attempt_id' => $attempt->id,
            'amount' => '500.00',
            'commissionable_amount' => '400.00',
            'reason' => 'Refund approved after dispute review.',
            'idempotency_key' => $key,
        ];

        $this->actingAs($this->admin)->post($url, $payload)->assertRedirect();

        $gatewayRefund = GatewayRefundAttempt::query()->sole();
        $payment = Payment::query()->where('order_id', $attempt->payment->order_id)->sole();
        $this->assertSame('pending', $gatewayRefund->status);
        $this->assertSame('paid', $payment->status);
        $this->assertSame(0, PaymentRefund::query()->count());
        $this->assertSame('150.00', $this->provider->fresh()->wallet_balance);

        $reconcileUrl = "{$url}/{$gatewayRefund->id}/reconcile";
        $this->actingAs($this->admin)->post($reconcileUrl)->assertRedirect();
        $this->assertSame('pending', $gatewayRefund->fresh()->status);
        $this->assertSame(0, PaymentRefund::query()->count());

        $this->actingAs($this->admin)->post($reconcileUrl)->assertRedirect();

        $this->assertSame('succeeded', $gatewayRefund->fresh()->status);
        $this->assertSame('partially_refunded', $payment->fresh()->status);
        $this->assertDatabaseHas('payment_refunds', [
            'payment_id' => $payment->id,
            'payment_attempt_id' => $attempt->id,
            'amount' => '500.00',
            'commissionable_amount' => '400.00',
            'commission_reversed_amount' => '60.00',
            'gateway_refund_reference' => 'refund-reference-1',
        ]);
        $this->assertSame('90.00', $this->provider->fresh()->wallet_balance);

        Http::assertSent(function (Request $request) use ($key): bool {
            $query = [];
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return str_contains($request->url(), 'merchantTransIDvalidationAPI.php')
                && ($query['bank_tran_id'] ?? null) === 'bank-refund-test'
                && ($query['refund_amount'] ?? null) === '500.00'
                && ($query['refe_id'] ?? null) === $key;
        });
    }

    private function createCompletedOnlineOrder(): PaymentAttempt
    {
        $transactionId = null;
        Http::fake([
            'https://sandbox.sslcommerz.com/gwprocess/v4/api.php' => function (Request $request) use (&$transactionId) {
                $transactionId = $request['tran_id'];

                return Http::response([
                    'status' => 'SUCCESS',
                    'GatewayPageURL' => 'https://sandbox.sslcommerz.com/gwprocess/v4/gw.php?session=test',
                ]);
            },
            'https://sandbox.sslcommerz.com/validator/api/validationserverAPI.php*' => function () use (&$transactionId) {
                return Http::response([
                    'status' => 'VALID',
                    'tran_id' => $transactionId,
                    'val_id' => 'validation-refund-test',
                    'amount' => '1100.00',
                    'currency_type' => 'BDT',
                    'bank_tran_id' => 'bank-refund-test',
                ]);
            },
        ]);

        $this->actingAs($this->customer)->post('/book', $this->bookingPayload($this->service, $this->address, $this->slot, [
            'payment_method' => 'sslcommerz',
            'payment_phone' => '01712345678',
        ]))->assertSessionHasNoErrors();

        $attempt = PaymentAttempt::query()->with('payment.order')->sole();
        $this->post('/payments/sslcommerz/success', [
            'tran_id' => $attempt->transaction_id,
            'val_id' => 'validation-refund-test',
        ])->assertSessionHas('success');

        $workflow = app(OrderWorkflow::class);
        $order = $workflow->assignProvider($attempt->payment->order, $this->provider, $this->admin);
        $order = $workflow->acceptAssignment($order, $this->provider->user);
        $order = $workflow->startWork($order, $this->provider->user);
        $workflow->completeOrder($order, $this->provider->user);

        return $attempt->fresh(['payment.order']);
    }

    private function resolveDispute(Order $order): Dispute
    {
        $workflow = app(DisputeWorkflow::class);
        $dispute = $workflow->open($order, $this->admin, 'Service quality', 'The customer reported incomplete work.');

        return $workflow->update(
            $dispute,
            $this->admin,
            DisputeStatus::Resolved,
            null,
            'Approved an online refund.',
        );
    }
}
