<?php

use App\Support\PhoneNumbers;

test('Nigerian numbers are read in the forms people type them', function (string $typed) {
    expect(PhoneNumbers::normalize($typed))->toBe('+2348031234567');
})->with([
    '08031234567',
    '0803 123 4567',
    '0803-123-4567',
    '(0803) 123 4567',
    '2348031234567',
    '+2348031234567',
    '+234 803 123 4567',
    '002348031234567',
]);

test('numbers with another country code keep it', function () {
    expect(PhoneNumbers::normalize('+44 7400 123456'))->toBe('+447400123456');
});

test('what is not a mobile number is refused', function (?string $typed) {
    expect(PhoneNumbers::normalize($typed))->toBeNull();
})->with([null, '', '12345', 'not a number', '0201234567', '+2340803', str_repeat('1', 40)]);

test('numbers are texted in Nigeria only, unless more countries are set', function () {
    expect(PhoneNumbers::canText('+2348031234567'))->toBeTrue()
        ->and(PhoneNumbers::canText('+447400123456'))->toBeFalse();

    config(['services.sms.countries' => 'NG, gb']);

    expect(PhoneNumbers::canText('+447400123456'))->toBeTrue()
        ->and(PhoneNumbers::textedCountries())->toBe(['NG', 'GB']);
});

test('log-in limits count a number the same however it is typed', function () {
    expect(PhoneNumbers::loginKey('0803 123 4567'))->toBe(PhoneNumbers::loginKey('+2348031234567'))
        ->and(PhoneNumbers::loginKey(' Ada@Example.com '))->toBe('ada@example.com');
});

test('a masked number shows only its start and end', function () {
    expect(PhoneNumbers::mask('+2348031234567'))->toBe('+234 ••• ••• 4567');
});
