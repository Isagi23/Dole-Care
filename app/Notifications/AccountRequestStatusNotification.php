<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountRequestStatusNotification extends Notification
{
    public function __construct(
        public readonly bool $approved,
        public readonly ?string $role = null,
        public readonly ?string $reason = null
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        if ($this->approved) {
            $roleLabel = $this->role ?: 'Staff';

            return (new MailMessage)
                ->subject('DOLE-CARE: Your Account Request Has Been Approved')
                ->greeting("Hello {$notifiable->name},")
                ->line("Your DOLE-CARE portal account has been approved with the role: {$roleLabel}.")
                ->action('Sign In to DOLE-CARE', route('login'))
                ->line('Please keep your credentials confidential in accordance with RA 10173 (Data Privacy Act of 2012).')
                ->salutation('DOLE-CARE System — Bukidnon Field Office');
        }

        $mail = (new MailMessage)
            ->subject('DOLE-CARE: Account Request Update')
            ->greeting("Hello {$notifiable->name},")
            ->line('Your DOLE-CARE account request was declined by an administrator.');

        if ($this->reason) {
            $mail->line("Reason: {$this->reason}");
        }

        return $mail
            ->line('If you believe this was a mistake, please contact your DOLE Field Office Administrator or re-submit your request with updated details.')
            ->salutation('DOLE-CARE System — Bukidnon Field Office');
    }
}
