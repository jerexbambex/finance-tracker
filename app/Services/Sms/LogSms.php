<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Log;

/** Writes texts to the log instead of sending them: for local development. */
class LogSms implements SmsSender
{
    public function canSend(): bool
    {
        return true;
    }

    public function send(string $to, string $message): void
    {
        Log::info('SMS to '.$to.': '.$message);
    }
}
