<?php

namespace App\Notifications;

use App\Enums\NotificationEvent;
use App\Models\Order;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Customer-facing order updates. Queued so mail can never delay the request that caused it;
 * OrderWorkflow and PlaceBooking send it only after their transaction has committed.
 */
class CustomerOrderUpdate extends Notification implements ShouldQueue
{
    public function __construct(
        public Order $order,
        public NotificationEvent $event,
        public ?string $reason = null,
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
            'url' => '/customer/orders/'.$this->order->order_number,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->title())
            ->greeting('Hello,')
            ->line($this->message())
            ->line('When: '.$this->when())
            ->line('Order: '.$this->order->order_number);

        if ($this->event === NotificationEvent::OrderCancelled && $this->reason !== null) {
            $mail->line('Reason: '.$this->reason);
        }

        return $mail
            ->action('View your order', url('/customer/orders/'.$this->order->order_number))
            ->line('Thank you for using '.(string) config('app.name').'.');
    }

    private function title(): string
    {
        $number = $this->order->order_number;

        return match ($this->event) {
            NotificationEvent::OrderPlaced => "Booking received: {$number}",
            NotificationEvent::AssignmentAccepted => "Provider confirmed: {$number}",
            NotificationEvent::AssignmentDeclined => "Finding a new provider: {$number}",
            NotificationEvent::WorkStarted => "Work started: {$number}",
            NotificationEvent::OrderCompleted => "Booking completed: {$number}",
            NotificationEvent::OrderCancelled => "Booking cancelled: {$number}",
            default => "Order update: {$number}",
        };
    }

    private function message(): string
    {
        $provider = $this->order->provider?->user->name ?? 'Your provider';

        return match ($this->event) {
            NotificationEvent::OrderPlaced => "We received your booking for {$this->when()}. We will assign a provider and let you know.",
            NotificationEvent::AssignmentAccepted => "{$provider} accepted your booking for {$this->when()}.",
            NotificationEvent::AssignmentDeclined => "The assigned provider can no longer take booking {$this->order->order_number}. We are finding another provider for {$this->when()}.",
            NotificationEvent::WorkStarted => "{$provider} started work on booking {$this->order->order_number}.",
            NotificationEvent::OrderCompleted => "Booking {$this->order->order_number} is complete. Thank you for using ".(string) config('app.name').'.',
            NotificationEvent::OrderCancelled => "Booking {$this->order->order_number} for {$this->when()} was cancelled.",
            default => "Booking {$this->order->order_number} was updated.",
        };
    }

    private function when(): string
    {
        $slot = $this->order->timeSlot?->displayLabel() ?? 'the scheduled time';

        return $this->order->scheduled_date->format('D, j M Y').' ('.$slot.')';
    }
}
