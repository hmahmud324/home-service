<?php

namespace Tests\Feature\Marketplace;

use App\Actions\Orders\OrderWorkflow;
use App\Actions\Orders\PlaceBooking;
use App\Enums\DisputeStatus;
use App\Enums\NotificationEvent;
use App\Models\Dispute;
use App\Models\DisputeEvidence;
use App\Models\Order;
use App\Models\Provider;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\TimeSlot;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

class CustomerDisputeTest extends MarketplaceTestCase
{
    private User $customer;

    private User $admin;

    private ServiceArea $area;

    private TimeSlot $slot;

    private Service $service;

    private Provider $provider;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'marketplace.provider_acceptance_required' => true,
            'queue.default' => 'sync',
        ]);
        $this->customer = $this->makeUser('customer');
        $this->admin = $this->makeUser('admin');
        $this->area = $this->makeArea();
        $this->slot = $this->makeSlot();
        $this->service = $this->makeService();
        $this->provider = $this->makeProvider([$this->service->id], [$this->area->id]);
        $address = $this->makeAddress($this->customer, $this->area);
        $this->order = app(PlaceBooking::class)->handle(
            $this->customer,
            $this->bookingPayload($this->service, $address, $this->slot),
        );
    }

    public function test_customer_can_submit_a_completed_order_dispute_with_private_evidence(): void
    {
        Storage::fake('local');
        $this->completeOrder();

        $this->actingAs($this->customer)
            ->get("/customer/orders/{$this->order->order_number}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('can_submit_dispute', true));

        $this->actingAs($this->customer)
            ->post("/customer/orders/{$this->order->order_number}/disputes", [
                'category' => 'Incomplete repair',
                'description' => 'The repair did not resolve the reported issue.',
                'evidence' => [UploadedFile::fake()->image('repair.png')->size(300)],
            ])
            ->assertRedirect();

        $dispute = Dispute::query()->with('evidence')->sole();
        $this->assertSame(DisputeStatus::Open, $dispute->status);
        $this->assertNull($dispute->opened_by_admin_id);
        $this->assertSame($this->customer->id, (int) $dispute->opened_by_customer_id);
        $this->assertSame($this->order->id, (int) $dispute->order_id);
        $this->assertSame(1, $dispute->evidence->count());
        $evidence = $dispute->evidence->sole();
        Storage::disk('local')->assertExists($evidence->storage_path);

        $event = $dispute->events()->sole();
        $this->assertNull($event->actor_admin_id);
        $this->assertSame($this->customer->id, (int) $event->actor_user_id);
        $this->assertSame(
            NotificationEvent::DisputeOpened->value,
            $this->admin->notifications()->sole()->data['event'],
        );

        $this->actingAs($this->customer)
            ->get("/admin/disputes/{$dispute->id}/evidence/{$evidence->id}")
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->get("/admin/disputes/{$dispute->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('dispute.opened_by', $this->customer->name)
                ->has('dispute.evidence', 1));

        $this->actingAs($this->admin)
            ->get("/admin/disputes/{$dispute->id}/evidence/{$evidence->id}")
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
    }

    public function test_customer_cannot_submit_for_another_customers_order(): void
    {
        $this->completeOrder();
        $otherCustomer = $this->makeUser('customer');

        $this->actingAs($otherCustomer)
            ->post("/customer/orders/{$this->order->order_number}/disputes", [
                'category' => 'Issue',
                'description' => 'This order belongs to someone else.',
            ])
            ->assertForbidden();

        $this->assertSame(0, Dispute::query()->count());
        $this->assertSame(0, $this->admin->notifications()->count());
    }

    public function test_customer_cannot_submit_for_an_incomplete_or_expired_order(): void
    {
        $this->actingAs($this->customer)
            ->post("/customer/orders/{$this->order->order_number}/disputes", [
                'category' => 'Issue',
                'description' => 'The order is not complete.',
            ])
            ->assertSessionHasErrors('order');

        $this->assertSame(0, Dispute::query()->count());

        Carbon::setTestNow(now()->subDays(8));
        try {
            $this->completeOrder();
        } finally {
            Carbon::setTestNow();
        }

        $this->actingAs($this->customer)
            ->post("/customer/orders/{$this->order->order_number}/disputes", [
                'category' => 'Issue',
                'description' => 'The dispute deadline has passed.',
            ])
            ->assertSessionHasErrors('order');

        $this->assertSame(0, Dispute::query()->count());
    }

    public function test_evidence_count_and_file_types_are_validated(): void
    {
        $this->completeOrder();
        $url = "/customer/orders/{$this->order->order_number}/disputes";

        $this->actingAs($this->customer)
            ->post($url, [
                'category' => 'Issue',
                'description' => 'Too many images.',
                'evidence' => array_fill(0, 6, UploadedFile::fake()->image('evidence.png')),
            ])
            ->assertSessionHasErrors('evidence');

        $this->actingAs($this->customer)
            ->post($url, [
                'category' => 'Issue',
                'description' => 'Invalid file type.',
                'evidence' => [UploadedFile::fake()->create('notes.pdf', 100, 'application/pdf')],
            ])
            ->assertSessionHasErrors('evidence.0');

        $this->assertSame(0, Dispute::query()->count());
        $this->assertSame(0, DisputeEvidence::query()->count());
    }

    public function test_customer_dispute_migration_rolls_back_and_reapplies_without_customer_cases(): void
    {
        $migration = require database_path('migrations/2026_12_12_000006_enable_customer_dispute_submissions.php');

        $migration->down();
        $migration->up();

        $this->assertTrue(Schema::hasColumn('disputes', 'opened_by_customer_id'));
        $this->assertTrue(Schema::hasColumn('dispute_events', 'actor_user_id'));
        $this->assertTrue(Schema::hasTable('dispute_evidence'));
    }

    private function completeOrder(): void
    {
        $workflow = app(OrderWorkflow::class);
        $order = $workflow->assignProvider($this->order, $this->provider, $this->admin);
        $order = $workflow->acceptAssignment($order, $this->provider->user);
        $order = $workflow->startWork($order, $this->provider->user);
        $this->order = $workflow->completeOrder($order, $this->provider->user, cashCollected: true);
    }
}
