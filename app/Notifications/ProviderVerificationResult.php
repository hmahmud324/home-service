<?php

namespace App\Notifications;

use App\Enums\NotificationEvent;
use App\Enums\VerificationStatus;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a provider the result of the admin's verification review. Queued; the admin controller
 * sends it after the status change has been saved. NID data is never included.
 */
class ProviderVerificationResult extends Notification implements ShouldQueue
{
    public function __construct(
        public VerificationStatus $status,
        public ?string $notes = null,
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
            'event' => NotificationEvent::VerificationDecided->value,
            'title' => $this->title(),
            'message' => $this->message(),
            'status' => $this->status->value,
            'url' => '/provider/profile',
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->title())
            ->greeting(__('Hello,'))
            ->line($this->message());

        if ($this->notes !== null && $this->notes !== '') {
            $mail->line(__('Admin note:').' '.$this->notes);
        }

        return $mail->action(__('Open your profile'), url('/provider/profile'));
    }

    private function title(): string
    {
        return match ($this->status) {
            VerificationStatus::Approved => __('Your provider application is approved'),
            VerificationStatus::Rejected => __('Your provider application was not approved'),
            VerificationStatus::Suspended => __('Your provider account is suspended'),
            VerificationStatus::Pending => __('Your provider application is under review'),
        };
    }

    private function message(): string
    {
        return match ($this->status) {
            VerificationStatus::Approved => __('Your provider account is approved. You can now be assigned jobs.'),
            VerificationStatus::Rejected => __('Your provider application was not approved. You can update your profile and submit it again.'),
            VerificationStatus::Suspended => __('Your provider account has been suspended. Contact support for details.'),
            VerificationStatus::Pending => __('Your provider application is waiting for review.'),
        };
    }
}
