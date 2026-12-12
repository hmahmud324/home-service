<?php

namespace Tests\Feature\Marketplace;

use App\Actions\Orders\OrderWorkflow;
use App\Actions\Orders\PlaceBooking;
use App\Enums\DisputeStatus;
use App\Models\Dispute;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\Provider;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\TimeSlot;
use App\Models\User;
use App\Notifications\CustomerRefundRecorded;
use App\Services\DisputeWorkflow;
use App\Services\ProviderCommissionSettlementService;
use App\Support\Money;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

class AdminRefundTest extends MarketplaceTestCase
{
    private User $admin;

    private User $customer;

    private ServiceArea $area;

    private TimeSlot $slot;

    private Service $service;

    private Provider $provider;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();
        config(['marketplace.provider_acceptance_required' => true]);

        $this->admin = $this->makeUser('admin');
        $this->customer = $this->makeUser('customer');
        $this->area = $this->makeArea();
        $this->slot = $this->makeSlot();
        $this->service = $this->makeService('1000.00', '100.00');
        $this->provider = $this->makeProvider([$this->service->id], [$this->area->id]);
        $address = $this->makeAddress($this->customer, $this->area);
        $order = app(PlaceBooking::class)->handle(
            $this->customer,
            $this->bookingPayload($this->service, $address, $this->slot),
        );
        $workflow = app(OrderWorkflow::class);
        $order = $workflow->assignProvider($order, $this->provider, $this->admin);
        $order = $workflow->acceptAssignment($order, $this->provider->user);
        $order = $workflow->startWork($order, $this->provider->user);
        $this->order = $workflow->completeOrder($order, $this->provider->user, cashCollected: true);
    }

    public function test_admin_can_record_partial_cash_refunds_and_reverse_commission_once(): void
    {
        $this->resolveDispute();
        Notification::fake();
        $firstKey = (string) Str::uuid();

        $this->recordRefund('500.00', '400.00', $firstKey)->assertRedirect();

        $payment = Payment::query()->where('order_id', $this->order->id)->sole();
        $this->assertSame('partially_refunded', $payment->status);
        $this->assertSame('90.00', $this->provider->fresh()->wallet_balance);
        $this->assertDatabaseHas('payment_refunds', [
            'payment_id' => $payment->id,
            'amount' => '500.00',
            'commissionable_amount' => '400.00',
            'commission_reversed_amount' => '60.00',
        ]);
        $this->assertDatabaseHas('provider_wallet_transactions', [
            'provider_id' => $this->provider->id,
            'order_id' => $this->order->id,
            'type' => 'commission_refund',
            'amount' => '-60.00',
        ]);

        $this->recordRefund('500.00', '400.00', $firstKey)->assertRedirect();
        $this->recordRefund('600.00', '600.00', (string) Str::uuid())->assertRedirect();

        $this->assertSame(2, PaymentRefund::query()->count());
        $this->assertSame('refunded', $payment->fresh()->status);
        $this->assertNotNull($payment->fresh()->refunded_at);
        $this->assertSame('0.00', $this->provider->fresh()->wallet_balance);
        Notification::assertSentToTimes($this->customer, CustomerRefundRecorded::class, 2);
        $this->assertDatabaseHas('admin_activity_logs', [
            'actor_admin_id' => $this->admin->id,
            'action' => 'admin.orders.refunds.store',
            'subject_type' => 'Order',
            'subject_id' => $this->order->id,
        ]);
    }

    public function test_commission_already_settled_becomes_a_provider_credit_after_refund(): void
    {
        $this->resolveDispute();
        app(ProviderCommissionSettlementService::class)->record(
            $this->provider,
            $this->admin,
            Money::toMinor('150.00'),
            'cash',
            null,
            (string) Str::uuid(),
        );
        $this->assertSame('0.00', $this->provider->fresh()->wallet_balance);

        $this->recordRefund('1100.00', '1000.00', (string) Str::uuid())->assertRedirect();

        $this->assertSame('-150.00', $this->provider->fresh()->wallet_balance);
        $this->assertDatabaseHas('provider_wallet_transactions', [
            'provider_id' => $this->provider->id,
            'type' => 'commission_refund',
            'amount' => '-150.00',
        ]);
    }

    public function test_refunds_require_an_eligible_order_and_cannot_exceed_paid_amount(): void
    {
        $this->recordRefund('100.00', '100.00', (string) Str::uuid())
            ->assertSessionHasErrors('order');
        $this->assertSame(0, PaymentRefund::query()->count());

        $this->resolveDispute();
        $this->recordRefund('1100.01', '1000.00', (string) Str::uuid())
            ->assertSessionHasErrors('order');
        $this->assertSame(0, PaymentRefund::query()->count());
        $this->assertSame('paid', Payment::query()->where('order_id', $this->order->id)->sole()->status);
    }

    public function test_customers_cannot_record_refunds_and_refund_history_cannot_be_changed(): void
    {
        $this->resolveDispute();
        $this->actingAs($this->customer)
            ->post("/admin/orders/{$this->order->order_number}/refunds", [
                'amount' => '100.00',
                'commissionable_amount' => '100.00',
                'reason' => 'This should be forbidden.',
                'idempotency_key' => (string) Str::uuid(),
            ])
            ->assertForbidden();
        $this->assertSame(0, PaymentRefund::query()->count());

        $this->recordRefund('100.00', '100.00', (string) Str::uuid())->assertRedirect();
        $refund = PaymentRefund::query()->sole();

        try {
            DB::table('payment_refunds')->where('id', $refund->id)->update(['reason' => 'edited']);
            $this->fail('Refund history should be append-only.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('append-only', $e->getMessage());
        }
    }

    private function resolveDispute(): Dispute
    {
        $workflow = app(DisputeWorkflow::class);
        $dispute = $workflow->open($this->order, $this->admin, 'Service quality', 'The customer reported incomplete work.');

        return $workflow->update(
            $dispute,
            $this->admin,
            DisputeStatus::Resolved,
            null,
            'Approved a cash refund.',
        );
    }

    private function recordRefund(string $amount, string $commissionableAmount, string $key)
    {
        return $this->actingAs($this->admin)
            ->post("/admin/orders/{$this->order->order_number}/refunds", [
                'amount' => $amount,
                'commissionable_amount' => $commissionableAmount,
                'reason' => 'Refund verified with the customer.',
                'idempotency_key' => $key,
            ]);
    }
}
