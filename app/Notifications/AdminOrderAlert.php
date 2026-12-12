<?php

namespace App\Notifications;

use App\Enums\NotificationEvent;
use App\Models\Order;
use Carbon\CarbonImmutable;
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
            ->greeting(__('Hello,'))
            ->line($this->message())
            ->line(__('Area:').' '.$this->order->serviceArea->name)
            ->line(__('Order:').' '.$this->order->order_number)
            ->action(__('Find a provider'), url('/admin/orders/'.$this->order->order_number));
    }

    private function title(): string
    {
        return match ($this->event) {
            NotificationEvent::OrderNeedsReassignment => __('Order needs a provider: :number', ['number' => $this->order->order_number]),
            default => __('Order alert: :number', ['number' => $this->order->order_number]),
        };
    }

    private function message(): string
    {
        $slot = $this->order->timeSlot?->displayLabel() ?? __('the scheduled time');

        return match ($this->event) {
            NotificationEvent::OrderNeedsReassignment => __('Order :number for :when in :area has no provider. Assign a new one from the order page.', [
                'number' => $this->order->order_number,
                'when' => CarbonImmutable::parse($this->order->scheduled_date)
                    ->translatedFormat('D, j M Y').' ('.$slot.')',
                'area' => $this->order->serviceArea->name,
            ]),
            default => __('Order :number needs attention.', ['number' => $this->order->order_number]),
        };
    }
}
