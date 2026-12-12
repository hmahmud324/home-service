<?php

namespace Tests\Feature\Marketplace;

use App\Actions\Orders\OrderWorkflow;
use App\Actions\Orders\PlaceBooking;
use App\Models\Provider;
use App\Models\ProviderWalletTransaction;
use App\Models\User;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

class AdminCommissionSettlementTest extends MarketplaceTestCase
{
    /**
     * @return array{admin: User, customer: User, provider: Provider}
     */
    private function providerWithCommissionDue(): array
    {
        $customer = $this->makeUser('customer');
        $admin = $this->makeUser('admin');
        $area = $this->makeArea();
        $slot = $this->makeSlot();
        $service = $this->makeService('1000.00', '100.00');
        $provider = $this->makeProvider([$service->id], [$area->id]);
        $address = $this->makeAddress($customer, $area);
        $order = app(PlaceBooking::class)->handle(
            $customer,
            $this->bookingPayload($service, $address, $slot),
        );

        $workflow = app(OrderWorkflow::class);
        $order = $workflow->assignProvider($order, $provider, $admin);
        $order = $workflow->acceptAssignment($order, $provider->user);
        $order = $workflow->startWork($order, $provider->user);
        $workflow->completeOrder($order, $provider->user, cashCollected: true);

        return ['admin' => $admin, 'customer' => $customer, 'provider' => $provider];
    }

    public function test_admin_can_record_a_partial_settlement_and_retries_are_idempotent(): void
    {
        ['admin' => $admin, 'provider' => $provider] = $this->providerWithCommissionDue();
        $payload = [
            'amount' => '50.00',
            'method' => 'bank_transfer',
            'external_reference' => 'BANK-RECEIPT-001',
            'idempotency_key' => (string) Str::uuid(),
        ];

        $this->actingAs($admin)
            ->post("/admin/providers/{$provider->id}/wallet/settlements", $payload)
            ->assertRedirect();

        $this->assertSame('100.00', $provider->fresh()->wallet_balance);
        $settlement = ProviderWalletTransaction::query()
            ->where('provider_id', $provider->id)
            ->where('type', 'commission_settlement')
            ->sole();
        $this->assertSame('-50.00', $settlement->amount);
        $this->assertSame('bank_transfer', $settlement->settlement_method);
        $this->assertSame('BANK-RECEIPT-001', $settlement->external_reference);
        $this->assertSame($admin->id, (int) $settlement->created_by_user_id);

        $this->actingAs($admin)
            ->post("/admin/providers/{$provider->id}/wallet/settlements", $payload)
            ->assertRedirect();

        $this->assertSame(2, ProviderWalletTransaction::query()->where('provider_id', $provider->id)->count());
        $this->assertSame('100.00', $provider->fresh()->wallet_balance);

        $this->actingAs($admin)
            ->get("/admin/providers/{$provider->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->component('marketplace/admin/ProviderShow')
                ->where('wallet.balance_due', '100.00')
                ->has('wallet.transactions.data', 2)
                ->where('wallet.transactions.data.0.order_number', null)
                ->where('wallet.transactions.data.0.type', 'commission_settlement')
                ->where('wallet.transactions.data.0.method', 'bank_transfer')
                ->where('wallet.transactions.data.0.created_by', $admin->name));

    }

    public function test_settlement_cannot_exceed_balance_and_non_admins_cannot_record_it(): void
    {
        ['admin' => $admin, 'customer' => $customer, 'provider' => $provider] = $this->providerWithCommissionDue();
        $payload = [
            'amount' => '150.01',
            'method' => 'cash',
            'external_reference' => null,
            'idempotency_key' => (string) Str::uuid(),
        ];

        $this->actingAs($admin)
            ->post("/admin/providers/{$provider->id}/wallet/settlements", $payload)
            ->assertSessionHasErrors('order');

        $this->assertSame('150.00', $provider->fresh()->wallet_balance);
        $this->assertSame(1, ProviderWalletTransaction::query()->where('provider_id', $provider->id)->count());

        $payload['amount'] = '10.00';
        $this->actingAs($customer)
            ->post("/admin/providers/{$provider->id}/wallet/settlements", $payload)
            ->assertForbidden();

        $this->assertSame('150.00', $provider->fresh()->wallet_balance);
    }

    public function test_electronic_settlement_requires_a_receipt_reference(): void
    {
        ['admin' => $admin, 'provider' => $provider] = $this->providerWithCommissionDue();

        $this->actingAs($admin)
            ->post("/admin/providers/{$provider->id}/wallet/settlements", [
                'amount' => '25.00',
                'method' => 'mobile_money',
                'external_reference' => '',
                'idempotency_key' => (string) Str::uuid(),
            ])
            ->assertSessionHasErrors('external_reference');

        $this->assertSame('150.00', $provider->fresh()->wallet_balance);
    }
}
