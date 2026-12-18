<?php

namespace App\Services\Sms;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Sends texts through Termii (https://developer.termii.com/messaging-api).
 * The dnd channel reaches numbers on Do Not Disturb too, which a one-time
 * code must; it needs a sender ID Termii has approved.
 */
class TermiiSms implements SmsSender
{
    /**
     * @param  array{api_key?: ?string, sender_id?: ?string, base_url?: ?string, channel?: ?string}  $config
     */
    public function __construct(private array $config) {}

    public function canSend(): bool
    {
        return filled($this->config['api_key'] ?? null) && filled($this->config['sender_id'] ?? null);
    }

    public function send(string $to, string $message): void
    {
        if (! $this->canSend()) {
            throw new SmsNotSent('Termii is not set up.');
        }

        try {
            $response = Http::baseUrl(rtrim((string) ($this->config['base_url'] ?? 'https://api.ng.termii.com'), '/'))
                ->acceptJson()
                ->timeout(15)
                ->post('/api/sms/send', [
                    'api_key' => $this->config['api_key'],
                    // Termii takes the number without its plus.
                    'to' => ltrim($to, '+'),
                    'from' => $this->config['sender_id'],
                    'sms' => $message,
                    'type' => 'plain',
                    'channel' => $this->config['channel'] ?? 'dnd',
                ]);
        } catch (ConnectionException $e) {
            throw new SmsNotSent('Termii could not be reached.', previous: $e);
        }

        if ($response->failed() || $response->json('message_id') === null) {
            // Never log the message: it holds the code.
            Log::warning('Termii refused a text', ['status' => $response->status(), 'reply' => $response->json('message')]);

            throw new SmsNotSent('Termii refused the text.');
        }
    }
}
