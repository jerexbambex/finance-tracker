<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent when the app's log-in PIN changes, so a change nobody asked for is noticed. */
class PinChanged extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $name) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your Penniepal PIN was changed')
            ->greeting("Hello {$this->name},")
            ->line('The PIN you use to log in to the Penniepal app was just changed.')
            ->line("If that wasn't you, reset your password straight away: it also logs every phone out of your account.");
    }
}
