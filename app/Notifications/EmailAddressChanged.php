<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Sent to the old address when an account's email changes, so its owner
 * hears about a change they didn't make. The new address is masked.
 */
class EmailAddressChanged extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $name, public string $newEmail) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your Penniepal email address was changed')
            ->greeting("Hello {$this->name},")
            ->line('The email address on your Penniepal account was changed to '.self::mask($this->newEmail).'.')
            ->line('If you made this change, there is nothing else to do.')
            ->line('If you did not, write to privacy@penniepal.com straight away so we can secure your account.');
    }

    /** j•••@example.com: enough to recognise, not enough to read. */
    public static function mask(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return Str::substr($local, 0, 1).'•••@'.$domain;
    }
}
