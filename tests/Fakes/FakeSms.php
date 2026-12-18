<?php

namespace Tests\Fakes;

use App\Services\Sms\SmsNotSent;
use App\Services\Sms\SmsSender;

/** Keeps texts instead of sending them; bind it with FakeSms::bind(). */
class FakeSms implements SmsSender
{
    /** @var list<array{to: string, message: string}> */
    public array $sent = [];

    public bool $fails = false;

    public function __construct(public bool $available = true) {}

    public static function bind(bool $available = true): self
    {
        $fake = new self($available);
        app()->instance(SmsSender::class, $fake);

        return $fake;
    }

    public function canSend(): bool
    {
        return $this->available;
    }

    public function send(string $to, string $message): void
    {
        if (! $this->available || $this->fails) {
            throw new SmsNotSent('Not sent.');
        }
        $this->sent[] = ['to' => $to, 'message' => $message];
    }

    /** The code in the last text. */
    public function lastCode(): string
    {
        preg_match('/\b(\d{6})\b/', end($this->sent)['message'] ?? '', $match);

        return $match[1] ?? '';
    }
}
