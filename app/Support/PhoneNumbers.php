<?php

namespace App\Support;

use Propaganistas\LaravelPhone\PhoneNumber;
use Throwable;

/**
 * Reads a mobile number the way people type it in Nigeria (0803 123 4567,
 * 234803…, +234 803…) or any number with its country code, and gives it in
 * E.164, the one form numbers are stored and looked up in.
 */
class PhoneNumbers
{
    /** Numbers without a country code are taken to be Nigerian. */
    public const DEFAULT_COUNTRY = 'NG';

    /** +2348031234567, or null when it isn't a valid mobile number. */
    public static function normalize(?string $input): ?string
    {
        $digits = preg_replace('/[\s\-().]/', '', (string) $input) ?? '';
        if ($digits === '' || strlen($digits) > 20) {
            return null;
        }
        if (str_starts_with($digits, '00')) {
            $digits = '+'.substr($digits, 2);
        } elseif (preg_match('/^234\d{10}$/', $digits)) {
            $digits = '+'.$digits;
        }

        try {
            $number = new PhoneNumber($digits, self::DEFAULT_COUNTRY);

            return $number->isValid() && $number->isOfType(['mobile', 'fixed_line_or_mobile'])
                ? $number->formatE164()
                : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Whether a number can be added to an account: texts go only to the
     * countries in services.sms.countries (Nigeria unless set), so nobody
     * can run up the bill sending codes to premium numbers abroad.
     */
    public static function canText(string $e164): bool
    {
        try {
            $country = (new PhoneNumber($e164))->getCountry();
        } catch (Throwable) {
            return false;
        }

        return in_array($country, self::textedCountries(), true);
    }

    /** @return list<string> ISO codes, such as NG */
    public static function textedCountries(): array
    {
        $countries = array_map(
            fn (string $code) => strtoupper(trim($code)),
            explode(',', (string) config('services.sms.countries', self::DEFAULT_COUNTRY)),
        );

        return array_values(array_filter($countries));
    }

    /** The key login limits count by: the E.164 number when it is one, else what was typed. */
    public static function loginKey(?string $input): string
    {
        $input = mb_strtolower(trim((string) $input));

        return str_contains($input, '@') ? $input : (self::normalize($input) ?? $input);
    }

    /** +234 ••• ••• 4567: enough to recognise, not enough to read. */
    public static function mask(string $e164): string
    {
        return mb_substr($e164, 0, 4).' ••• ••• '.mb_substr($e164, -4);
    }
}
