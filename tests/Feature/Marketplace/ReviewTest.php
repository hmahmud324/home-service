<?php

namespace Tests\Feature\Marketplace;

use App\Actions\Orders\OrderWorkflow;
use App\Actions\Orders\PlaceBooking;
use App\Models\Order;
use App\Models\Provider;
use App\Models\Review;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\TimeSlot;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

class ReviewTest extends MarketplaceTestCase
{
    private User $customer;

    private User $admin;

    private ServiceArea $area;

    private TimeSlot $slot;

    private Service $service;

    private Provider $provider;

    protected function setUp(): void
    {
        parent::setUp();
        config(['marketplace.provider_acceptance_required' => true]);

        $this->customer = $this->makeUser('customer');
        $this->admin = $this->makeUser('admin');
        $this->area = $this->makeArea();
        $this->slot = $this->makeSlot();
        $this->service = $this->makeService();
        $this->provider = $this->makeProvider([$this->service->id], [$this->area->id]);
    }

    private function completedOrder(User $customer, int $daysAhead = 1): Order
    {
        $address = $this->makeAddress($customer, $this->area);
        $order = app(PlaceBooking::class)->handle(
            $customer,
            $this->bookingPayload($this->service, $address, $this->slot, [
                'scheduled_date' => $this->dateFromToday($daysAhead),
            ]),
        );

        $workflow = app(OrderWorkflow::class);
        $order = $workflow->assignProvider($order, $this->provider, $this->admin);
        $order = $workflow->acceptAssignment($order, $this->provider->user);
        $order = $workflow->startWork($order, $this->provider->user);

        return $workflow->completeOrder($order, $this->provider->user, cashCollected: true);
    }

    public function test_customer_can_review_their_completed_order_once(): void
    {
        $order = $this->completedOrder($this->customer);

        $this->actingAs($this->customer)
            ->get("/customer/orders/{$order->order_number}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('order.can_review', true)
                ->where('order.review', null));

        $this->actingAs($this->customer)
            ->post("/customer/orders/{$order->order_number}/review", [
                'rating' => 4,
                'comment' => 'The service was prompt and careful.',
            ])
            ->assertRedirect();

        $review = Review::query()->where('order_id', $order->id)->sole();
        $this->assertSame(4, $review->rating);
        $this->assertSame('The service was prompt and careful.', $review->comment);
        $this->assertSame('4.00', $this->provider->fresh()->avg_rating);

        $this->actingAs($this->customer)
            ->post("/customer/orders/{$order->order_number}/review", [
                'rating' => 5,
                'comment' => 'A second review is not allowed.',
            ])
            ->assertSessionHasErrors('order');

        $this->assertSame(1, Review::query()->where('order_id', $order->id)->count());
        $this->actingAs($this->customer)
            ->get("/customer/orders/{$order->order_number}")
            ->assertInertia(fn (Assert $page) => $page
                ->where('order.can_review', false)
                ->where('order.review.rating', 4)
                ->where('order.review.comment', 'The service was prompt and careful.'));
    }

    public function test_only_the_order_customer_can_review_a_completed_order(): void
    {
        $order = $this->completedOrder($this->customer);

        $this->actingAs($this->makeUser('customer'))
            ->post("/customer/orders/{$order->order_number}/review", ['rating' => 5])
            ->assertForbidden();

        $this->actingAs($this->provider->user)
            ->post("/customer/orders/{$order->order_number}/review", ['rating' => 5])
            ->assertForbidden();

        $this->assertSame(0, Review::query()->count());
    }

    public function test_order_must_be_completed_before_it_can_be_reviewed(): void
    {
        $address = $this->makeAddress($this->customer, $this->area);
        $order = app(PlaceBooking::class)->handle(
            $this->customer,
            $this->bookingPayload($this->service, $address, $this->slot),
        );

        $this->actingAs($this->customer)
            ->post("/customer/orders/{$order->order_number}/review", ['rating' => 5])
            ->assertForbidden();

        $this->assertSame(0, Review::query()->count());
    }

    public function test_rating_and_comment_are_validated(): void
    {
        $order = $this->completedOrder($this->customer);

        $this->actingAs($this->customer)
            ->post("/customer/orders/{$order->order_number}/review", [
                'rating' => 0,
                'comment' => str_repeat('x', 2001),
            ])
            ->assertSessionHasErrors(['rating', 'comment']);

        $this->assertSame(0, Review::query()->count());
    }

    public function test_rating_trigger_recalculates_on_insert_update_and_delete(): void
    {
        $firstOrder = $this->completedOrder($this->customer);
        $secondCustomer = $this->makeUser('customer');
        $secondOrder = $this->completedOrder($secondCustomer, 2);

        $this->actingAs($this->customer)
            ->post("/customer/orders/{$firstOrder->order_number}/review", ['rating' => 5])
            ->assertRedirect();
        $this->actingAs($secondCustomer)
            ->post("/customer/orders/{$secondOrder->order_number}/review", ['rating' => 4])
            ->assertRedirect();

        $this->assertSame('4.50', $this->provider->fresh()->avg_rating);

        DB::table('reviews')->where('order_id', $firstOrder->id)->update(['rating' => 3]);
        $this->assertSame('3.50', $this->provider->fresh()->avg_rating);

        DB::table('reviews')->where('order_id', $secondOrder->id)->delete();
        $this->assertSame('3.00', $this->provider->fresh()->avg_rating);

        DB::table('reviews')->where('order_id', $firstOrder->id)->delete();
        $this->assertSame('0.00', $this->provider->fresh()->avg_rating);
    }

    public function test_database_enforces_unique_order_and_rating_range(): void
    {
        $reviewedOrder = $this->completedOrder($this->customer);
        $unreviewedOrder = $this->completedOrder($this->makeUser('customer'), 2);
        $this->actingAs($this->customer)
            ->post("/customer/orders/{$reviewedOrder->order_number}/review", ['rating' => 5])
            ->assertRedirect();

        try {
            DB::transaction(fn () => DB::table('reviews')->insert([
                'order_id' => $reviewedOrder->id,
                'customer_id' => $this->customer->id,
                'provider_id' => $this->provider->id,
                'rating' => 4,
            ]));
            $this->fail('The database should prevent a second review for one order.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('reviews_order_id_unique', $e->getMessage());
        }

        try {
            DB::transaction(fn () => DB::table('reviews')->insert([
                'order_id' => $unreviewedOrder->id,
                'customer_id' => $unreviewedOrder->customer_id,
                'provider_id' => $unreviewedOrder->provider_id,
                'rating' => 6,
            ]));
            $this->fail('The database should reject ratings outside the 1 to 5 range.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('reviews_rating_check', $e->getMessage());
        }
    }
}
