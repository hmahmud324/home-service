<?php

namespace App\Notifications;

use App\Enums\NotificationEvent;
use App\Models\Order;
use Carbon\CarbonImmutable;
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
            ->greeting(__('Hello,'))
            ->line($this->message())
            ->line(__('When:').' '.$this->when())
            ->line(__('Order:').' '.$this->order->order_number);

        if ($this->event === NotificationEvent::OrderCancelled && $this->reason !== null) {
            $mail->line(__('Reason:').' '.$this->reason);
        }

        return $mail
            ->action(__('View your order'), url('/customer/orders/'.$this->order->order_number))
            ->line(__('Thank you for using :app_name.', ['app_name' => config('app.name')]));
    }

    private function title(): string
    {
        $number = $this->order->order_number;

        return match ($this->event) {
            NotificationEvent::OrderPlaced => __('Booking received: :number', ['number' => $number]),
            NotificationEvent::AssignmentAccepted => __('Provider confirmed: :number', ['number' => $number]),
            NotificationEvent::AssignmentDeclined => __('Finding a new provider: :number', ['number' => $number]),
            NotificationEvent::WorkStarted => __('Work started: :number', ['number' => $number]),
            NotificationEvent::OrderCompleted => __('Booking completed: :number', ['number' => $number]),
            NotificationEvent::OrderCancelled => __('Booking cancelled: :number', ['number' => $number]),
            default => __('Order update: :number', ['number' => $number]),
        };
    }

    private function message(): string
    {
        $provider = $this->order->provider?->user->name ?? __('Your provider');

        return match ($this->event) {
            NotificationEvent::OrderPlaced => __('We received your booking for :when. We will assign a provider and let you know.', ['when' => $this->when()]),
            NotificationEvent::AssignmentAccepted => __(':provider accepted your booking for :when.', ['provider' => $provider, 'when' => $this->when()]),
            NotificationEvent::AssignmentDeclined => __('The assigned provider can no longer take booking :number. We are finding another provider for :when.', ['number' => $this->order->order_number, 'when' => $this->when()]),
            NotificationEvent::WorkStarted => __(':provider started work on booking :number.', ['provider' => $provider, 'number' => $this->order->order_number]),
            NotificationEvent::OrderCompleted => __('Booking :number is complete. Thank you for using :app_name.', ['number' => $this->order->order_number, 'app_name' => config('app.name')]),
            NotificationEvent::OrderCancelled => __('Booking :number for :when was cancelled.', ['number' => $this->order->order_number, 'when' => $this->when()]),
            default => __('Booking :number was updated.', ['number' => $this->order->order_number]),
        };
    }

    private function when(): string
    {
        $slot = $this->order->timeSlot?->displayLabel() ?? __('the scheduled time');

        return CarbonImmutable::parse($this->order->scheduled_date)
            ->translatedFormat('D, j M Y').' ('.$slot.')';
    }
}
