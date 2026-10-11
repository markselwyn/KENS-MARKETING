<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class StaffAccessGranted extends Notification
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
            ->subject('Your staff account has been approved')
            ->greeting("Hello {$notifiable->name},")
            ->line('The administrator has granted you access to the system.')
            ->line('Your staff account is now active, and you can log in using the email address and password you registered with.')
            ->action('Log In to the System', route('staff.login'))
            ->line('Welcome to the system!');
    }
}
