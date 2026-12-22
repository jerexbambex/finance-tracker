<?php

namespace App\Support;

use Closure;

/** The rules a log-in PIN follows: 6 digits, and not one of the first guesses. */
class Pins
{
    /** @return array<int, mixed> */
    public static function rules(): array
    {
        return [
            'required',
            'string',
            'digits:6',
            function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && self::tooEasy($value)) {
                    $fail('Choose a PIN that is harder to guess, not one digit over and over or a run like 123456.');
                }
            },
        ];
    }

    /** One digit repeated, a run up or down, or a short pattern repeated (121212, 123123). */
    public static function tooEasy(string $pin): bool
    {
        if (preg_match('/^(\d\d)\1\1$/', $pin) || preg_match('/^(\d\d\d)\1$/', $pin)) {
            return true;
        }

        $digits = array_map('intval', str_split($pin));
        $steps = array_unique(array_map(
            fn (int $i) => ($digits[$i + 1] - $digits[$i] + 10) % 10,
            range(0, count($digits) - 2),
        ));

        return count($steps) === 1 && in_array(reset($steps), [0, 1, 9], true);
    }
}
