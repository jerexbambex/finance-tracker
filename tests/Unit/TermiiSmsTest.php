<?php

use App\Services\Sms\SmsNotSent;
use App\Services\Sms\TermiiSms;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function termii(array $config = []): TermiiSms
{
    return new TermiiSms([...['api_key' => 'key', 'sender_id' => 'Penniepal', 'base_url' => 'https://termii.test', 'channel' => 'dnd'], ...$config]);
}

test('a text goes to Termii on the dnd channel, without the plus', function () {
    Http::fake(['termii.test/*' => Http::response(['message_id' => '123', 'message' => 'Successfully Sent'])]);

    termii()->send('+2348031234567', 'Your code is 123456.');

    Http::assertSent(fn (Request $request) => $request->url() === 'https://termii.test/api/sms/send'
        && $request['to'] === '2348031234567'
        && $request['from'] === 'Penniepal'
        && $request['channel'] === 'dnd'
        && $request['api_key'] === 'key'
        && $request['sms'] === 'Your code is 123456.');
});

test('a refused text throws', function () {
    Http::fake(['termii.test/*' => Http::response(['message' => 'Insufficient balance'], 400)]);

    termii()->send('+2348031234567', 'Your code is 123456.');
})->throws(SmsNotSent::class);

test('without a key or sender ID nothing can be sent', function () {
    expect(termii(['api_key' => null])->canSend())->toBeFalse()
        ->and(termii(['sender_id' => ''])->canSend())->toBeFalse()
        ->and(termii()->canSend())->toBeTrue();
});
