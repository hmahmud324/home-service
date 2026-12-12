<?php

namespace Tests\Feature\Marketplace;

use App\Actions\Orders\OrderWorkflow;
use App\Actions\Orders\PlaceBooking;
use App\Enums\DisputeStatus;
use App\Enums\ProviderPayoutStatus;
use App\Exceptions\BookingException;
use App\Models\GatewayRefundAttempt;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\Provider;
use App\Models\ProviderPayoutEvent;
use App\Models\ProviderPayoutReturn;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\TimeSlot;
use App\Models\User;
use App\Services\DisputeWorkflow;
use App\Services\ProviderPayoutService;
use App\Support\Money;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ProviderPayoutTest extends MarketplaceTestCase
{
    private User $admin;

    private ServiceArea $area;

    private TimeSlot $slot;

    private Service $service;

    private Provider $provider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->makeUser('admin');
        $this->area = $this->makeArea();
        $this->slot = $this->makeSlot();
        $this->service = $this->makeService('1000.00', '100.00');
        $this->provider = $this->makeProvider([$this->service->id], [$this->area->id]);
    }

    public function test_only_mature_online_earnings_are_available_and_pending_payout_reserves_them(): void
    {
        [$matureOrder, $matureEarnings] = $this->completedOnlineOrder(ageDays: 8);
        $this->completedOnlineOrder(ageDays: 2);
        $this->completedCashOrder();

        $service = app(ProviderPayoutService::class);
        $this->assertSame(
            Money::fromMinor($matureEarnings),
            $service->summary($this->provider)['available_amount'],
        );
        $payout = $service->initiate(
            $this->provider,
            $this->admin,
            intdiv($matureEarnings, 2),
            'bank_transfer',
            $key = (string) Str::uuid(),
        );
        $retry = $service->initiate(
            $this->provider,
            $this->admin,
            intdiv($matureEarnings, 2),
            'bank_transfer',
            $key,
        );

        $this->assertSame($payout->id, $retry->id);
        $this->assertSame(1, ProviderPayoutEvent::query()->where('provider_payout_id', $payout->id)->count());
        $this->assertSame(
            Money::fromMinor($matureEarnings - intdiv($matureEarnings, 2)),
            $service->summary($this->provider)['available_amount'],
        );

        $service->transition(
            $this->provider,
            $payout,
            $this->admin,
            ProviderPayoutStatus::Failed,
            null,
            'Bank account could not be verified.',
        );

        $this->assertSame(ProviderPayoutStatus::Failed, $payout->fresh()->status);
        $this->assertSame(
            Money::fromMinor($matureEarnings),
            $service->summary($this->provider)['available_amount'],
        );
        $this->assertDatabaseHas('provider_payout_events', [
            'provider_payout_id' => $payout->id,
            'event_type' => 'failed',
            'note' => 'Bank account could not be verified.',
        ]);
        $this->actingAs($this->provider->user)
            ->get('/provider/wallet')
            ->assertInertia(fn ($page) => $page
                ->where('payouts.records.data.0.failure_reason', 'Bank account could not be verified.'));
        $this->assertSame($this->provider->id, (int) $matureOrder->provider_id);
    }

    public function test_open_dispute_and_pending_refund_hold_payouts_and_block_transfer(): void
    {
        [$order, $earnings, $attempt] = $this->completedOnlineOrder(ageDays: 8);
        $service = app(ProviderPayoutService::class);
        $payout = $service->initiate(
            $this->provider,
            $this->admin,
            $earnings,
            'mobile_money',
            (string) Str::uuid(),
        );

        $disputes = app(DisputeWorkflow::class);
        $dispute = $disputes->open($order, $this->admin, 'Service concern', 'Needs review.');
        $this->assertSame('0.00', $service->summary($this->provider)['available_amount']);

        try {
            $service->transition(
                $this->provider,
                $payout,
                $this->admin,
                ProviderPayoutStatus::Paid,
                'TRANSFER-001',
                null,
            );
            $this->fail('A payout with disputed earnings should not be transferred.');
        } catch (BookingException $exception) {
            $this->assertStringContainsString('on hold', $exception->getMessage());
        }

        $disputes->update($dispute, $this->admin, DisputeStatus::Resolved, null, 'Issue was resolved.');
        $service->transition(
            $this->provider,
            $payout,
            $this->admin,
            ProviderPayoutStatus::Failed,
            null,
            'Funds were not transferred.',
        );
        $this->assertSame(Money::fromMinor($earnings), $service->summary($this->provider)['available_amount']);

        GatewayRefundAttempt::forceCreate([
            'payment_id' => Payment::query()->where('order_id', $order->id)->sole()->id,
            'payment_attempt_id' => $attempt->id,
            'created_by_admin_id' => $this->admin->id,
            'idempotency_key' => (string) Str::uuid(),
            'amount' => '100.00',
            'commissionable_amount' => '100.00',
            'reason' => 'Refund review pending.',
            'status' => 'pending',
        ]);
        $this->assertSame('0.00', $service->summary($this->provider)['available_amount']);
        $this->assertSame(ProviderPayoutStatus::Failed, $payout->fresh()->status);
    }

    public function test_paid_payout_returns_restore_only_the_confirmed_amount_and_are_audited(): void
    {
        [, $earnings] = $this->completedOnlineOrder(ageDays: 8);
        $service = app(ProviderPayoutService::class);
        $payout = $service->initiate(
            $this->provider,
            $this->admin,
            $earnings,
            'bank_transfer',
            (string) Str::uuid(),
        );
        $service->transition(
            $this->provider,
            $payout,
            $this->admin,
            ProviderPayoutStatus::Paid,
            'BANK-TRANSFER-002',
            null,
        );

        $returnKey = (string) Str::uuid();
        $returned = $service->recordReturn(
            $this->provider,
            $payout,
            $this->admin,
            2500,
            'BANK-RETURN-002',
            'Transfer returned by receiving bank.',
            $returnKey,
        );
        $retry = $service->recordReturn(
            $this->provider,
            $payout,
            $this->admin,
            2500,
            'BANK-RETURN-002',
            'Transfer returned by receiving bank.',
            $returnKey,
        );

        $this->assertSame($returned->id, $retry->id);
        $this->assertSame(1, ProviderPayoutReturn::query()->where('provider_payout_id', $payout->id)->count());
        $this->assertSame(3, ProviderPayoutEvent::query()->where('provider_payout_id', $payout->id)->count());
        $this->assertSame(
            Money::fromMinor(2500),
            $service->summary($this->provider)['available_amount'],
        );

        $this->expectException(BookingException::class);
        $service->recordReturn(
            $this->provider,
            $payout,
            $this->admin,
            $earnings,
            'BANK-RETURN-OVER',
            'Over the remaining amount.',
            (string) Str::uuid(),
        );
    }

    public function test_provider_can_only_view_their_own_payout_history(): void
    {
        [$order, $earnings] = $this->completedOnlineOrder(ageDays: 8);
        $payout = app(ProviderPayoutService::class)->initiate(
            $this->provider,
            $this->admin,
            $earnings,
            'bank_transfer',
            (string) Str::uuid(),
        );

        $this->actingAs($this->admin)
            ->get("/admin/providers/{$this->provider->id}")
            ->assertInertia(fn ($page) => $page
                ->component('marketplace/admin/ProviderShow')
                ->where('payouts.available_amount', '0.00')
                ->where('payouts.records.data.0.id', $payout->id)
                ->where('payouts.records.data.0.status', 'pending'));

        $this->actingAs($this->provider->user)
            ->get('/provider/wallet')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('marketplace/provider/Wallet')
                ->where('payouts.records.data.0.id', $payout->id)
                ->where('payouts.records.data.0.status', 'pending'));

        $otherProvider = $this->makeProvider([], [], 'approved');
        $this->actingAs($otherProvider->user)
            ->get("/admin/providers/{$this->provider->id}")
            ->assertForbidden();

        $this->assertSame('completed', $order->fresh()->status->value);
    }

    public function test_payout_migration_rolls_back_and_reapplies_without_history(): void
    {
        $migration = require database_path('migrations/2026_12_12_000007_create_provider_payouts.php');

        $migration->down();
        $this->assertFalse(Schema::hasTable('provider_payouts'));
        $migration->up();
        $this->assertTrue(Schema::hasTable('provider_payouts'));
        $this->assertTrue(Schema::hasTable('provider_payout_returns'));
        $this->assertTrue(Schema::hasTable('provider_payout_events'));
    }

    /**
     * @return array{Order, int, PaymentAttempt}
     */
    private function completedOnlineOrder(int $ageDays): array
    {
        $customer = $this->makeUser('customer');
        $address = $this->makeAddress($customer, $this->area);
        $order = app(PlaceBooking::class)->handle(
            $customer,
            $this->bookingPayload($this->service, $address, $this->slot, [
                'payment_method' => 'sslcommerz',
                'payment_phone' => '+8801712345678',
                'idempotency_key' => (string) Str::uuid(),
            ]),
        );
        $payment = Payment::query()->where('order_id', $order->id)->sole();
        $attempt = PaymentAttempt::forceCreate([
            'payment_id' => $payment->id,
            'gateway' => 'sslcommerz',
            'transaction_id' => Str::upper(Str::random(20)),
            'status' => 'paid',
            'amount' => $payment->amount,
            'currency' => $payment->currency,
            'bank_transaction_id' => Str::upper(Str::random(15)),
            'expires_at' => now()->addMinutes(15),
            'paid_at' => now(),
        ]);
        $payment->forceFill(['status' => 'paid', 'paid_at' => now()])->save();

        $workflow = app(OrderWorkflow::class);
        $order = $workflow->assignProvider($order, $this->provider, $this->admin);
        $order = $workflow->acceptAssignment($order, $this->provider->user);
        $order = $workflow->startWork($order, $this->provider->user);
        $order = $workflow->completeOrder($order, $this->provider->user);
        $order->forceFill(['completed_at' => now()->subDays($ageDays)])->save();

        return [
            $order->refresh(),
            Money::toMinor((string) $payment->amount) - Money::toMinor((string) $order->platform_commission),
            $attempt,
        ];
    }

    private function completedCashOrder(): Order
    {
        $customer = $this->makeUser('customer');
        $address = $this->makeAddress($customer, $this->area);
        $order = app(PlaceBooking::class)->handle(
            $customer,
            $this->bookingPayload($this->service, $address, $this->slot, [
                'idempotency_key' => (string) Str::uuid(),
            ]),
        );
        $workflow = app(OrderWorkflow::class);
        $order = $workflow->assignProvider($order, $this->provider, $this->admin);
        $order = $workflow->acceptAssignment($order, $this->provider->user);
        $order = $workflow->startWork($order, $this->provider->user);

        return $workflow->completeOrder($order, $this->provider->user, cashCollected: true);
    }
}
