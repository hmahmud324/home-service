<?php

namespace App\Notifications;

use App\Enums\NotificationEvent;
use App\Models\Order;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Provider-facing job updates: a new assignment, a job taken away by reassignment, or a
 * cancellation. Queued and only sent by OrderWorkflow after the transaction committed.
 */
class ProviderJobUpdate extends Notification implements ShouldQueue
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
            'url' => '/provider/jobs/'.$this->order->order_number,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->title())
            ->greeting('Hello,')
            ->line($this->message())
            ->line('When: '.$this->when())
            ->line('Area: '.$this->order->serviceArea->name)
            ->line('Order: '.$this->order->order_number);

        if ($this->reason !== null) {
            $mail->line('Note: '.$this->reason);
        }

        return $mail->action('Open the job', url('/provider/jobs/'.$this->order->order_number));
    }

    private function title(): string
    {
        $number = $this->order->order_number;

        return match ($this->event) {
            NotificationEvent::ProviderAssigned => "New job: {$number}",
            NotificationEvent::OrderReassigned => "Job reassigned: {$number}",
            NotificationEvent::OrderCancelled => "Job cancelled: {$number}",
            default => "Job update: {$number}",
        };
    }

    private function message(): string
    {
        $number = $this->order->order_number;

        return match ($this->event) {
            NotificationEvent::ProviderAssigned => "You have been assigned order {$number} in ".$this->order->serviceArea->name.'. Please accept or decline it from your dashboard.',
            NotificationEvent::OrderReassigned => "Order {$number} is no longer assigned to you; an admin assigned it to another provider.",
            NotificationEvent::OrderCancelled => "Order {$number} was cancelled and is no longer in your schedule.",
            default => "Order {$number} was updated.",
        };
    }

    private function when(): string
    {
        $slot = $this->order->timeSlot?->displayLabel() ?? 'the scheduled time';

        return $this->order->scheduled_date->format('D, j M Y').' ('.$slot.')';
    }
}
