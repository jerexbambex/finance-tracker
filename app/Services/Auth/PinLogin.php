<?php

namespace App\Services\Auth;

use App\Models\TrustedDevice;
use App\Models\User;
use App\Notifications\LogInCode;
use App\Services\Sms\SmsNotSent;
use App\Services\Sms\SmsSender;
use App\Support\PhoneNumbers;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Logging in to the app with the account's 6-digit PIN.
 *
 * A phone the account trusts sends the PIN with its token. Any other phone
 * first gets a code, sent to the email or number that was typed, then sends
 * the PIN with that code's challenge. So nobody can try PINs without the
 * phone or the code, and 5 wrong PINs in a row stop the PIN until the
 * password sets a new one. An account with no PIN logs in with its password.
 */
class PinLogin
{
    public const CODE_TTL_MINUTES = 10;

    /** Wrong codes one challenge takes before it is thrown away. */
    public const MAX_WRONG_CODES = 5;

    /** Wrong PINs in a row before the PIN stops working. */
    public const MAX_PIN_FAILURES = 5;

    public const LOCKED = 'Too many wrong PINs. Log in with your password to set a new one.';

    public function __construct(private SmsSender $sms) {}

    /** The account for an email, or a phone number as it was typed. */
    public function findUser(?string $email, ?string $phone): ?User
    {
        if (filled($email)) {
            return User::where('email', Str::lower($email))->first();
        }

        $e164 = PhoneNumbers::normalize($phone);

        return $e164 === null ? null : User::where('phone', $e164)->first();
    }

    /**
     * What the phone asks for next: "pin" (it's trusted), "code" (a code was
     * sent, and the PIN comes after it) or "password" (no PIN to log in with,
     * or it's locked). An unknown account answers "password", as one without
     * a PIN does.
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException on email or phone, when too many codes were sent
     */
    public function start(?string $email, ?string $phone, ?string $deviceToken): array
    {
        $user = $this->findUser($email, $phone);

        if ($user === null || $user->pin === null) {
            return ['method' => 'password'];
        }
        if ($this->locked($user)) {
            return ['method' => 'password', 'pinLocked' => true];
        }
        if (TrustedDevice::findFor($user, $deviceToken) !== null) {
            return ['method' => 'pin'];
        }

        $field = filled($email) ? 'email' : 'phone';
        $this->countCode($user, $field);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $sentTo = $this->sendCode($user, $field, $code);
        $challengeToken = Str::random(64);
        $expiresAt = now()->addMinutes(self::CODE_TTL_MINUTES);

        Cache::put($this->challengeKey($challengeToken), [
            'user_id' => $user->id,
            'code' => $this->hashCode($user, $code),
            'wrong' => 0,
            'verified' => false,
            'expires_at' => $expiresAt->getTimestamp(),
        ], $expiresAt);

        return [
            'method' => 'code',
            'challengeToken' => $challengeToken,
            'sentTo' => $sentTo,
            'expiresIn' => self::CODE_TTL_MINUTES * 60,
        ];
    }

    /**
     * Checks the code sent by start(). Once right, the challenge takes the PIN
     * for another CODE_TTL_MINUTES.
     *
     * @throws ValidationException on code
     */
    public function verifyCode(string $challengeToken, string $code): void
    {
        $key = $this->challengeKey($challengeToken);

        $this->oneAtATime($key, 'code', function () use ($key, $code) {
            $challenge = Cache::get($key);
            $user = $challenge === null ? null : User::find($challenge['user_id']);

            if ($user === null) {
                throw ValidationException::withMessages(['code' => ['This code has expired. Ask for a new one.']]);
            }
            if ($challenge['verified']) {
                return;
            }

            if (! hash_equals($challenge['code'], $this->hashCode($user, $code))) {
                $challenge['wrong']++;

                if ($challenge['wrong'] >= self::MAX_WRONG_CODES) {
                    Cache::forget($key);

                    throw ValidationException::withMessages(['code' => ['Too many wrong codes. Ask for a new one.']]);
                }

                // A wrong try doesn't give the code more time.
                Cache::put($key, $challenge, Carbon::createFromTimestamp($challenge['expires_at']));

                throw ValidationException::withMessages(['code' => ["That code isn't right. Check it and try again."]]);
            }

            Cache::put($key, [...$challenge, 'verified' => true], now()->addMinutes(self::CODE_TTL_MINUTES));
        });
    }

    /** The account whose code came back right on this challenge, while it lasts. */
    public function verifiedUser(string $challengeToken): ?User
    {
        $challenge = Cache::get($this->challengeKey($challengeToken));

        return ($challenge['verified'] ?? false) ? User::find($challenge['user_id']) : null;
    }

    public function forgetChallenge(string $challengeToken): void
    {
        Cache::forget($this->challengeKey($challengeToken));
    }

    /**
     * Checks a PIN. Wrong ones count against the account, whichever phone
     * sent them, and are checked one at a time, so sending many at once
     * can't buy more guesses.
     *
     * @throws ValidationException on $field: 422 for a wrong PIN, 423 when
     *                             there's no PIN to check (none set, or locked by this or earlier
     *                             wrong ones), so the app can turn to the password
     */
    public function checkPin(User $user, string $pin, string $field = 'pin'): void
    {
        $this->oneAtATime('pin-check:'.$user->id, $field, function () use ($user, $pin, $field) {
            $user->refresh();

            if ($user->pin === null) {
                throw ValidationException::withMessages([$field => ['This account has no PIN yet. Log in with your password to set one.']])
                    ->status(423);
            }
            if ($this->locked($user)) {
                throw ValidationException::withMessages([$field => [self::LOCKED]])->status(423);
            }

            if (! Hash::check($pin, $user->pin)) {
                User::whereKey($user->id)->increment('pin_failures');
                $left = self::MAX_PIN_FAILURES - $user->pin_failures - 1;

                if ($left <= 0) {
                    throw ValidationException::withMessages([$field => [self::LOCKED]])->status(423);
                }

                throw ValidationException::withMessages([$field => ["That PIN isn't right. {$left} ".Str::plural('try', $left).' left.']]);
            }

            if ($user->pin_failures > 0) {
                User::whereKey($user->id)->update(['pin_failures' => 0]);
            }
        });
    }

    /** Sets a new PIN, which also unlocks one that was locked. */
    public function setPin(User $user, string $pin): void
    {
        $user->forceFill([
            'pin' => $pin,
            'pin_set_at' => now(),
            'pin_failures' => 0,
        ])->save();
    }

    public function locked(User $user): bool
    {
        return $user->pin_failures >= self::MAX_PIN_FAILURES;
    }

    /**
     * Sends the code to what was typed: a text to the number, or an email.
     * When a text can't go, it's emailed instead. Returns where it went, masked.
     */
    private function sendCode(User $user, string $field, string $code): string
    {
        if ($field === 'phone' && $user->phone !== null) {
            try {
                $this->sms->send($user->phone, "Your Penniepal log-in code is {$code}. It expires in ".self::CODE_TTL_MINUTES." minutes. Don't share it with anyone.");

                return PhoneNumbers::mask($user->phone);
            } catch (SmsNotSent) {
                // The email gets it instead, below.
            }
        }

        $user->notify(new LogInCode($code, self::CODE_TTL_MINUTES));

        return self::maskEmail($user->email);
    }

    /**
     * 3 codes every 10 minutes and 10 a day for one account.
     *
     * @throws ValidationException on $field
     */
    private function countCode(User $user, string $field): void
    {
        foreach ([['pin-code:'.$user->id, 3, 600], ['pin-code-day:'.$user->id, 10, 86400]] as [$key, $max, $decay]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

                throw ValidationException::withMessages([$field => ["Too many codes were sent. Try again in {$minutes} ".Str::plural('minute', $minutes).'.']]);
            }
        }

        RateLimiter::hit('pin-code:'.$user->id, 600);
        RateLimiter::hit('pin-code-day:'.$user->id, 86400);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $check
     * @return T
     *
     * @throws ValidationException on $field
     */
    private function oneAtATime(string $name, string $field, callable $check): mixed
    {
        try {
            return Cache::lock($name.':lock', 10)->block(5, $check);
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages([$field => ['Another log-in is in progress. Try again.']]);
        }
    }

    private function hashCode(User $user, string $code): string
    {
        return hash_hmac('sha256', $user->id.'|'.$code, (string) config('app.key'));
    }

    private function challengeKey(string $challengeToken): string
    {
        return 'pin-login:'.hash('sha256', $challengeToken);
    }

    /** a•••@gmail.com */
    public static function maskEmail(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($name, 0, 1).'•••@'.$domain;
    }
}
