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
            ->greeting(__('Hello,'))
            ->line($this->message())
            ->line(__('Order:').' '.$this->order->order_number)
            ->action(__('View your order'), url('/customer/orders/'.$this->order->order_number))
            ->line(__('Contact support if you did not receive this refund.'));
    }

    private function title(): string
    {
        return __('Cash refund recorded: :number', ['number' => $this->order->order_number]);
    }

    private function message(): string
    {
        return __('A cash refund of :amount :currency was recorded for order :number. The provider returns cash outside the app.', [
            'amount' => $this->amount,
            'currency' => config('marketplace.currency'),
            'number' => $this->order->order_number,
        ]);
    }
}
