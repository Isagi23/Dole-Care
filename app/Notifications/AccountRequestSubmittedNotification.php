<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountRequestSubmittedNotification extends Notification
{
    public function __construct(
        public readonly User $applicant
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
        $role = $this->applicant->requested_role ?: 'Viewer';

        return (new MailMessage)
            ->subject("DOLE-CARE: New {$role} Account Request — {$this->applicant->name}")
            ->greeting('Hello Administrator,')
            ->line("{$this->applicant->name} ({$this->applicant->email}) has submitted an account request for DOLE-CARE.")
            ->line("Requested Role: {$role}".($this->applicant->employee_id ? " · Employee ID: {$this->applicant->employee_id}" : ''))
            ->action('Review Account Request', route('users.index'))
            ->line('Sign in to DOLE-CARE User Management to approve or decline this request.')
            ->salutation('DOLE-CARE System — Bukidnon Field Office');
    }
}
