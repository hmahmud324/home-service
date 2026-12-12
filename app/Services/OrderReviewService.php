<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Exceptions\BookingException;
use App\Models\Order;
use App\Models\Review;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class OrderReviewService
{
    public function submit(Order $order, User $customer, int $rating, ?string $comment): Review
    {
        if ($rating < 1 || $rating > 5) {
            throw new BookingException('Choose a rating from 1 to 5.');
        }

        return DB::transaction(function () use ($order, $customer, $rating, $comment) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);

            if (
                $order->status !== OrderStatus::Completed
                || (int) $order->customer_id !== (int) $customer->id
                || $order->provider_id === null
            ) {
                throw new BookingException('Only the customer of a completed order can review it.');
            }

            if (Review::query()->where('order_id', $order->id)->exists()) {
                throw new BookingException('This order has already been reviewed.');
            }

            return Review::forceCreate([
                'order_id' => $order->id,
                'customer_id' => $order->customer_id,
                'provider_id' => $order->provider_id,
                'rating' => $rating,
                'comment' => $comment,
            ]);
        });
    }
}
