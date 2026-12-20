<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Notifications\PhoneNumberRemoved;
use App\Services\Sms\SmsNotSent;
use App\Services\Sms\SmsSender;
use App\Support\PhoneNumbers;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Adds a phone number to an account. The number is texted a 6-digit code and
 * becomes the account's (and a way to log in) only once that code comes back,
 * so nobody can claim a number that isn't theirs. The number waiting for its
 * code is kept in the cache, not on the user.
 */
class PhoneVerification
{
    public const CODE_TTL_MINUTES = 10;

    /** Wrong codes one text takes before it is thrown away. */
    public const MAX_WRONG_CODES = 5;

    public function __construct(private SmsSender $sms) {}

    /** Whether this server can text codes, so numbers can be added. */
    public function available(): bool
    {
        return $this->sms->canSend();
    }

    /** The number waiting for its code, while that code is still good. */
    public function pending(User $user): ?string
    {
        $entry = $this->entry($user);

        return $entry['phone'] ?? null;
    }

    /**
     * Reads the number as typed, checks it can be added, and texts it a code.
     * Every reason it can't is a ValidationException on phone. Returns the
     * number in E.164. The website and the API both start here.
     *
     * @throws ValidationException on phone
     */
    public function start(User $user, string $input): string
    {
        $phone = PhoneNumbers::normalize($input);
        if ($phone === null) {
            throw ValidationException::withMessages(['phone' => ['Enter a valid mobile number, such as 0803 123 4567.']]);
        }
        if ($phone === $user->phone) {
            throw ValidationException::withMessages(['phone' => ['This number is already on your account.']]);
        }
        if (! PhoneNumbers::canText($phone)) {
            throw ValidationException::withMessages(['phone' => [PhoneNumbers::textedCountries() === ['NG']
                ? 'We can only text Nigerian numbers for now.'
                : "We can't text numbers in that country yet."]]);
        }

        try {
            $this->send($user, $phone);
        } catch (SmsNotSent) {
            throw ValidationException::withMessages(['phone' => [$this->available()
                ? "We couldn't send a text to this number. Try again in a few minutes."
                : "Phone numbers can't be added right now."]]);
        }

        return $phone;
    }

    /**
     * Texts a code to $phone (E.164) for the user to send back to verify().
     *
     * @throws ValidationException on phone, when too many codes were asked for
     * @throws SmsNotSent
     */
    public function send(User $user, string $phone): void
    {
        // Each text costs money and lands on someone's phone: a few per
        // account, and a few per number whoever asks, so no one can flood a
        // stranger's phone with codes.
        $limits = [
            ['phone-code-user:'.$user->id, 3, 10 * 60],
            ['phone-code-user-day:'.$user->id, 10, 24 * 60 * 60],
            ['phone-code-number:'.$phone, 5, 60 * 60],
        ];
        foreach ($limits as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

                throw ValidationException::withMessages([
                    'phone' => ['Too many codes were sent. Try again in '.$minutes.' '.($minutes === 1 ? 'minute' : 'minutes').'.'],
                ]);
            }
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $this->sms->send($phone, "Your Penniepal code is {$code}. It expires in ".self::CODE_TTL_MINUTES." minutes. Don't share it with anyone.");

        foreach ($limits as [$key, , $decay]) {
            RateLimiter::hit($key, $decay);
        }

        Cache::put($this->key($user), [
            'phone' => $phone,
            'code' => $this->hash($user, $code),
            'wrong' => 0,
            'expires_at' => now()->addMinutes(self::CODE_TTL_MINUTES)->getTimestamp(),
        ], now()->addMinutes(self::CODE_TTL_MINUTES));
    }

    /**
     * Checks $code against the last one texted. When it's right the number
     * becomes the user's, and is returned.
     *
     * @throws ValidationException on code
     */
    public function verify(User $user, string $code): string
    {
        // One check at a time, so parallel guesses can't get past the count.
        return Cache::lock('phone-verify-lock:'.$user->id, 10)->block(5, function () use ($user, $code) {
            $entry = $this->entry($user);
            if ($entry === null) {
                throw ValidationException::withMessages(['code' => ['This code has expired. Ask for a new one.']]);
            }

            if (! hash_equals($entry['code'], $this->hash($user, $code))) {
                $entry['wrong']++;
                if ($entry['wrong'] >= self::MAX_WRONG_CODES) {
                    Cache::forget($this->key($user));

                    throw ValidationException::withMessages(['code' => ['Too many wrong codes. Ask for a new one.']]);
                }
                Cache::put($this->key($user), $entry, $entry['expires_at'] - now()->getTimestamp());

                throw ValidationException::withMessages(['code' => ["That code isn't right. Check the text and try again."]]);
            }

            Cache::forget($this->key($user));
            $this->assign($user, $entry['phone']);

            return $entry['phone'];
        });
    }

    /** Takes the number off the account: it no longer logs in. */
    public function remove(User $user): void
    {
        Cache::forget($this->key($user));
        $user->forceFill(['phone' => null, 'phone_verified_at' => null])->save();
    }

    /**
     * Gives $phone to $user. A number belongs to whoever last proved they
     * have it: numbers are recycled, so an account that had it before loses
     * it, and is told by email.
     */
    private function assign(User $user, string $phone): void
    {
        $previous = DB::transaction(function () use ($user, $phone) {
            $holders = User::where('phone', $phone)->whereKeyNot($user->getKey())->lockForUpdate()->get();
            foreach ($holders as $holder) {
                $holder->forceFill(['phone' => null, 'phone_verified_at' => null])->save();
            }
            $user->forceFill(['phone' => $phone, 'phone_verified_at' => now()])->save();

            return $holders;
        });

        foreach ($previous as $holder) {
            $holder->notify(new PhoneNumberRemoved($holder->name, $phone));
        }
    }

    /**
     * @return array{phone: string, code: string, wrong: int, expires_at: int}|null
     */
    private function entry(User $user): ?array
    {
        $entry = Cache::get($this->key($user));

        return is_array($entry) && $entry['expires_at'] > now()->getTimestamp() ? $entry : null;
    }

    private function key(User $user): string
    {
        return 'phone-verification:'.$user->id;
    }

    private function hash(User $user, string $code): string
    {
        return hash_hmac('sha256', $user->id.'|'.$code, (string) config('app.key'));
    }
}
