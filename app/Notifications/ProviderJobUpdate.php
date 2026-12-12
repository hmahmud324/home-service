<?php

namespace App\Notifications;

use App\Enums\NotificationEvent;
use App\Models\Order;
use Carbon\CarbonImmutable;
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
            ->greeting(__('Hello,'))
            ->line($this->message())
            ->line(__('When:').' '.$this->when())
            ->line(__('Area:').' '.$this->order->serviceArea->name)
            ->line(__('Order:').' '.$this->order->order_number);

        if ($this->reason !== null) {
            $mail->line(__('Note:').' '.$this->reason);
        }

        return $mail->action(__('Open the job'), url('/provider/jobs/'.$this->order->order_number));
    }

    private function title(): string
    {
        $number = $this->order->order_number;

        return match ($this->event) {
            NotificationEvent::ProviderAssigned => __('New job: :number', ['number' => $number]),
            NotificationEvent::OrderReassigned => __('Job reassigned: :number', ['number' => $number]),
            NotificationEvent::OrderCancelled => __('Job cancelled: :number', ['number' => $number]),
            default => __('Job update: :number', ['number' => $number]),
        };
    }

    private function message(): string
    {
        $number = $this->order->order_number;

        return match ($this->event) {
            NotificationEvent::ProviderAssigned => __('You have been assigned order :number in :area. Please accept or decline it from your dashboard.', [
                'number' => $number,
                'area' => $this->order->serviceArea->name,
            ]),
            NotificationEvent::OrderReassigned => __('Order :number is no longer assigned to you; an admin assigned it to another provider.', ['number' => $number]),
            NotificationEvent::OrderCancelled => __('Order :number was cancelled and is no longer in your schedule.', ['number' => $number]),
            default => __('Order :number was updated.', ['number' => $number]),
        };
    }

    private function when(): string
    {
        $slot = $this->order->timeSlot?->displayLabel() ?? __('the scheduled time');

        return CarbonImmutable::parse($this->order->scheduled_date)
            ->translatedFormat('D, j M Y').' ('.$slot.')';
    }
}
