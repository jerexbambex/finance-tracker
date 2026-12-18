<?php

namespace App\Services\Sms;

/**
 * Sends text messages. Which one is used comes from services.sms.driver:
 * termii in production, log on a developer's machine.
 */
interface SmsSender
{
    /** Whether texts can be sent at all; without it, phone numbers can't be added. */
    public function canSend(): bool;

    /**
     * @param  string  $to  E.164, such as +2348031234567
     *
     * @throws SmsNotSent
     */
    public function send(string $to, string $message): void;
}
