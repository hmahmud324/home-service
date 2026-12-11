<?php

namespace Tests\Unit;

use App\Enums\OrderStatus;
use PHPUnit\Framework\TestCase;

class OrderStatusTest extends TestCase
{
    public function test_happy_path_is_allowed(): void
    {
        $this->assertTrue(OrderStatus::Pending->canTransitionTo(OrderStatus::Assigned));
        $this->assertTrue(OrderStatus::Assigned->canTransitionTo(OrderStatus::Accepted));
        $this->assertTrue(OrderStatus::Accepted->canTransitionTo(OrderStatus::InProgress));
        $this->assertTrue(OrderStatus::InProgress->canTransitionTo(OrderStatus::Completed));
    }

    public function test_cannot_skip_steps(): void
    {
        $this->assertFalse(OrderStatus::Pending->canTransitionTo(OrderStatus::Completed));
        $this->assertFalse(OrderStatus::Pending->canTransitionTo(OrderStatus::InProgress));
        $this->assertFalse(OrderStatus::Assigned->canTransitionTo(OrderStatus::Completed));
    }

    public function test_final_states_have_no_exit(): void
    {
        foreach ([OrderStatus::Completed, OrderStatus::Cancelled] as $final) {
            $this->assertTrue($final->isFinal());
            $this->assertSame([], $final->allowedTransitions());
        }
    }

    public function test_a_released_order_can_be_assigned_again(): void
    {
        $this->assertTrue(OrderStatus::ReassignmentRequired->canTransitionTo(OrderStatus::Assigned));
        $this->assertTrue(OrderStatus::Assigned->canTransitionTo(OrderStatus::ReassignmentRequired));
    }
}
