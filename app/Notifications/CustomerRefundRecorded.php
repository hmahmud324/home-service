<?php

namespace App\Notifications;

use App\Enums\NotificationEvent;
use App\Models\Order;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CustomerRefundRecorded extends Notification implements ShouldQueue
{
    public function __construct(
        private Order $order,
        private string $amount,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'event' => NotificationEvent::RefundRecorded->value,
            'title' => $this->title(),
            'message' => $this->message(),
            'order_number' => $this->order->order_number,
            'status' => $this->order->status->value,
            'url' => '/customer/orders/'.$this->order->order_number,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title())
            ->greeting('Hello,')
            ->line($this->message())
            ->line('Order: '.$this->order->order_number)
            ->action('View your order', url('/customer/orders/'.$this->order->order_number))
            ->line('Contact support if you did not receive this refund.');
    }

    private function title(): string
    {
        return "Cash refund recorded: {$this->order->order_number}";
    }

    private function message(): string
    {
        return "A cash refund of {$this->amount} ".config('marketplace.currency')
            ." was recorded for order {$this->order->order_number}. The provider returns cash outside the app.";
    }
}
