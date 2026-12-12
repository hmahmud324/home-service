<?php

namespace App\Notifications;

use App\Enums\NotificationEvent;
use App\Models\Dispute;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AdminDisputeAlert extends Notification implements ShouldQueue
{
    public function __construct(public Dispute $dispute) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'event' => NotificationEvent::DisputeOpened->value,
            'title' => $this->title(),
            'message' => $this->message(),
            'dispute_id' => $this->dispute->id,
            'order_number' => $this->dispute->order->order_number,
            'url' => '/admin/disputes/'.$this->dispute->id,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title())
            ->greeting(__('Hello,'))
            ->line($this->message())
            ->line(__('Category:').' '.$this->dispute->category)
            ->action(__('Review dispute'), url('/admin/disputes/'.$this->dispute->id));
    }

    private function title(): string
    {
        return __('New customer dispute: :number', [
            'number' => $this->dispute->order->order_number,
        ]);
    }

    private function message(): string
    {
        return __('A customer submitted a dispute for order :number.', [
            'number' => $this->dispute->order->order_number,
        ]);
    }
}
