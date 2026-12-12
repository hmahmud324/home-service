<?php

namespace Tests\Feature\Marketplace;

use App\Actions\Orders\PlaceBooking;
use App\Enums\DisputeStatus;
use App\Models\Dispute;
use App\Models\DisputeEvent;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

class AdminDisputeTest extends MarketplaceTestCase
{
    private User $admin;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->makeUser('admin');
        $customer = $this->makeUser('customer');
        $area = $this->makeArea();
        $slot = $this->makeSlot();
        $service = $this->makeService();
        $this->makeProvider([$service->id], [$area->id]);
        $address = $this->makeAddress($customer, $area);
        $this->order = app(PlaceBooking::class)->handle(
            $customer,
            $this->bookingPayload($service, $address, $slot),
        );
    }

    public function test_admin_can_open_and_review_an_audited_dispute(): void
    {
        $this->actingAs($this->admin)
            ->post("/admin/orders/{$this->order->order_number}/disputes", [
                'category' => 'Service quality',
                'description' => 'Customer reported that the repair was incomplete.',
            ])
            ->assertRedirect();

        $dispute = Dispute::query()->sole();
        $this->assertSame(DisputeStatus::Open, $dispute->status);
        $this->assertSame($this->admin->id, (int) $dispute->opened_by_admin_id);
        $this->assertSame($this->order->id, (int) $dispute->order_id);
        $this->assertSame('pending', $this->order->fresh()->status->value);
        $this->assertSame('opened', $dispute->events()->sole()->event_type);

        $this->actingAs($this->admin)
            ->get('/admin/disputes')
            ->assertInertia(fn (Assert $page) => $page
                ->component('marketplace/admin/Disputes')
                ->has('disputes.data', 1)
                ->where('disputes.data.0.category', 'Service quality'));

        $this->actingAs($this->admin)
            ->get("/admin/disputes/{$dispute->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->component('marketplace/admin/DisputeShow')
                ->where('dispute.description', 'Customer reported that the repair was incomplete.')
                ->where('dispute.events.0.type', 'opened'));
    }

    public function test_admin_assignment_resolution_and_notes_are_recorded_in_history(): void
    {
        $assignee = $this->makeUser('admin');
        $dispute = $this->createDispute();

        $this->actingAs($this->admin)
            ->put("/admin/disputes/{$dispute->id}", [
                'status' => DisputeStatus::UnderReview->value,
                'assigned_admin_id' => $assignee->id,
                'resolution_notes' => '',
            ])
            ->assertRedirect();

        $this->assertSame(DisputeStatus::UnderReview, $dispute->fresh()->status);
        $this->assertSame($assignee->id, (int) $dispute->fresh()->assigned_admin_id);
        $this->assertSame('status_changed', DisputeEvent::query()
            ->where('dispute_id', $dispute->id)
            ->orderByDesc('id')
            ->firstOrFail()->event_type);

        $this->actingAs($this->admin)
            ->put("/admin/disputes/{$dispute->id}", [
                'status' => DisputeStatus::Resolved->value,
                'assigned_admin_id' => $assignee->id,
                'resolution_notes' => 'Provider returned and completed the repair.',
            ])
            ->assertRedirect();

        $resolved = $dispute->fresh();
        $this->assertSame(DisputeStatus::Resolved, $resolved->status);
        $this->assertSame($this->admin->id, (int) $resolved->closed_by_admin_id);
        $this->assertNotNull($resolved->closed_at);
        $this->assertSame(3, $dispute->events()->count());
        $this->assertSame('Provider returned and completed the repair.', DisputeEvent::query()
            ->where('dispute_id', $dispute->id)
            ->orderByDesc('id')
            ->firstOrFail()->resolution_notes);

        $this->actingAs($this->admin)
            ->get("/admin/disputes/{$dispute->id}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('dispute.closed_by', $this->admin->name)
                ->where('dispute.resolution_notes', 'Provider returned and completed the repair.')
                ->where('dispute.events.1.to_assigned_admin', $assignee->name));
    }

    public function test_customers_and_providers_cannot_open_or_view_disputes(): void
    {
        $customer = $this->makeUser('customer');
        $provider = $this->makeUser('provider');
        $dispute = $this->createDispute();

        $this->actingAs($customer)
            ->get('/admin/disputes')
            ->assertForbidden();
        $this->actingAs($customer)
            ->get("/admin/disputes/{$dispute->id}")
            ->assertForbidden();
        $this->actingAs($provider)
            ->post("/admin/orders/{$this->order->order_number}/disputes", [
                'category' => 'Issue',
                'description' => 'This should be forbidden.',
            ])
            ->assertForbidden();
        $this->assertSame(1, Dispute::query()->count());
    }

    public function test_admin_can_open_multiple_cases_and_invalid_status_is_rejected(): void
    {
        $first = $this->createDispute();
        $this->actingAs($this->admin)
            ->post("/admin/orders/{$this->order->order_number}/disputes", [
                'category' => 'Billing question',
                'description' => 'A separate issue related to this order.',
            ])
            ->assertRedirect();

        $this->assertSame(2, Dispute::query()->where('order_id', $this->order->id)->count());

        $this->actingAs($this->admin)
            ->put("/admin/disputes/{$first->id}", [
                'status' => 'closed',
                'assigned_admin_id' => null,
                'resolution_notes' => '',
            ])
            ->assertSessionHasErrors('status');

        $this->assertSame(DisputeStatus::Open, $first->fresh()->status);

        $customer = $this->makeUser('customer');
        $this->actingAs($this->admin)
            ->put("/admin/disputes/{$first->id}", [
                'status' => DisputeStatus::Open->value,
                'assigned_admin_id' => $customer->id,
                'resolution_notes' => '',
            ])
            ->assertSessionHasErrors('assigned_admin_id');

        $this->assertNull($first->fresh()->assigned_admin_id);
    }

    public function test_dispute_history_is_append_only_and_cases_cannot_be_deleted(): void
    {
        $dispute = $this->createDispute();
        $event = DisputeEvent::query()->sole();

        try {
            DB::transaction(fn () => DB::table('dispute_events')
                ->where('id', $event->id)
                ->update(['note' => 'edited']));
            $this->fail('Dispute event history should be append-only.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('append-only', $e->getMessage());
        }

        try {
            DB::transaction(fn () => DB::table('disputes')->where('id', $dispute->id)->delete());
            $this->fail('Dispute cases should not be hard-deleted.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('disputes cannot be deleted', $e->getMessage());
        }
    }

    private function createDispute(): Dispute
    {
        $this->actingAs($this->admin)
            ->post("/admin/orders/{$this->order->order_number}/disputes", [
                'category' => 'Service quality',
                'description' => 'Issue requiring administrator follow-up.',
            ])
            ->assertRedirect();

        return Dispute::query()->latest('id')->firstOrFail();
    }
}
