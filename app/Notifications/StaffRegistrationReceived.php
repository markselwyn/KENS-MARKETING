<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class StaffRegistrationReceived extends Notification
{
    use Queueable;

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Staff account registration received')
            ->greeting("Hello {$notifiable->name},")
            ->line('Your staff account registration has been received successfully.')
            ->line('Your account is pending administrator approval. You will receive another email when access is granted.')
            ->action('Go to Staff Login', route('staff.login'))
            ->line('You will not be able to sign in until an administrator approves your account.');
    }
}
