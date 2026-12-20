<?php

namespace App\Services\Sms;

/** No driver set: nothing can be sent, so the app doesn't offer phone numbers. */
class NoSms implements SmsSender
{
    public function canSend(): bool
    {
        return false;
    }

    public function send(string $to, string $message): void
    {
        throw new SmsNotSent('Texts are not set up on this server.');
    }
}
