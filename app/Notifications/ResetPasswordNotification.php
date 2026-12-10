<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ResetPasswordNotification extends Notification
{
    use Queueable;

    public function __construct(public string $token) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $expireMinutes = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 30);
        $resetUrl = url(route('password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], false));

        return (new MailMessage)
            ->subject('Reset Your DOLE-CARE Password')
            ->greeting('Hello '.($notifiable->name ?? 'Staff').',')
            ->line('We received a request to reset the password for your DOLE-CARE Bukidnon Field Office account.')
            ->action('Reset Password', $resetUrl)
            ->line("This single-use reset link will expire in {$expireMinutes} minutes.")
            ->line('If you did not request a password reset, you can safely ignore this email — your password will remain unchanged.')
            ->salutation('DOLE-CARE System · DOLE Bukidnon Field Office');
    }
}
