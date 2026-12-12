<?php

namespace Tests\Feature\Marketplace;

use App\Actions\Orders\OrderWorkflow;
use App\Actions\Orders\PlaceBooking;
use Inertia\Testing\AssertableInertia as Assert;

class WalletTest extends MarketplaceTestCase
{
    public function test_provider_wallet_shows_only_its_own_commission_due(): void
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

        $this->actingAs($provider->user)
            ->get('/provider/wallet')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('marketplace/provider/Wallet')
                ->where('wallet.balance_due', '150.00')
                ->has('transactions.data', 1)
                ->where('transactions.data.0.order_number', $order->order_number)
                ->where('transactions.data.0.amount', '150.00'));

        $otherProvider = $this->makeProvider([], []);
        $this->actingAs($otherProvider->user)
            ->get('/provider/wallet')
            ->assertInertia(fn (Assert $page) => $page
                ->where('wallet.balance_due', '0.00')
                ->has('transactions.data', 0));

        $this->actingAs($customer)->get('/provider/wallet')->assertForbidden();
    }
}
