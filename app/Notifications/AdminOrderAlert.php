<?php

namespace App\Notifications;

use App\Enums\NotificationEvent;
use App\Models\Order;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Admin-facing alert: a provider declined and the order is back in the reassignment queue.
 * Queued and only sent by OrderWorkflow after the decline committed.
 */
class AdminOrderAlert extends Notification implements ShouldQueue
{
    public function __construct(
        public Order $order,
        public NotificationEvent $event,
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
            'event' => $this->event->value,
            'title' => $this->title(),
            'message' => $this->message(),
            'order_number' => $this->order->order_number,
            'status' => $this->order->status->value,
            'url' => '/admin/orders/'.$this->order->order_number,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title())
            ->greeting('Hello,')
            ->line($this->message())
            ->line('Area: '.$this->order->serviceArea->name)
            ->line('Order: '.$this->order->order_number)
            ->action('Find a provider', url('/admin/orders/'.$this->order->order_number));
    }

    private function title(): string
    {
        return match ($this->event) {
            NotificationEvent::OrderNeedsReassignment => "Order needs a provider: {$this->order->order_number}",
            default => "Order alert: {$this->order->order_number}",
        };
    }

    private function message(): string
    {
        $slot = $this->order->timeSlot?->displayLabel() ?? 'the scheduled time';

        return match ($this->event) {
            NotificationEvent::OrderNeedsReassignment => "Order {$this->order->order_number} for "
                .$this->order->scheduled_date->format('D, j M Y')." ({$slot}) in "
                .$this->order->serviceArea->name
                .' has no provider. Assign a new one from the order page.',
            default => "Order {$this->order->order_number} needs attention.",
        };
    }
}
