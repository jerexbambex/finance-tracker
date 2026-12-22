<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The code a phone needs before the PIN, the first time it logs in to the
 * account. Sent at once, not queued: the user is waiting for it.
 */
class LogInCode extends Notification
{
    public function __construct(public string $code, public int $minutes) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("{$this->code} is your Penniepal log-in code")
            ->line('Enter this code in the Penniepal app to log in on a new phone:')
            ->line("**{$this->code}**")
            ->line("It expires in {$this->minutes} minutes. Don't share it with anyone.")
            ->line("If you didn't try to log in, someone may know your email. You don't need to do anything: they can't log in without your PIN too.");
    }
}
