<?php

namespace App\Notifications;

use App\Support\PhoneNumbers;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent when another account proves it has this account's phone number (a
 * recycled number, usually): the number moves there and stops logging in
 * here. The email and password still work.
 */
class PhoneNumberRemoved extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $name, public string $phone) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your phone number was removed from Penniepal')
            ->greeting("Hello {$this->name},")
            ->line('The phone number '.PhoneNumbers::mask($this->phone).' was added to another Penniepal account by someone who received a code sent to it, so it no longer logs in to yours.')
            ->line('You can still log in with your email address and password, and add a new number in your profile settings.')
            ->line('If this number is still yours, write to privacy@penniepal.com straight away.');
    }
}
