<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * A long-lived token the mobile app trades for a new access/refresh pair.
 *
 * Only a SHA-256 hash is stored; the client holds "{id}|{secret}". Each use
 * rotates it: the old one is revoked and its access token deleted. Presenting
 * a revoked token means it was copied, so the whole family (every token from
 * that sign-in) is revoked.
 */
class RefreshToken extends Model
{
    use HasUuids, MassPrunable;

    protected $fillable = [
        'user_id',
        'family_id',
        'personal_access_token_id',
        'token_hash',
        'device_name',
        'expires_at',
        'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null && $this->expires_at->isFuture();
    }

    /** The sign-in an access token belongs to. */
    public static function familyOf(PersonalAccessToken $token): ?string
    {
        return static::where('personal_access_token_id', $token->getKey())->value('family_id');
    }

    /**
     * Issue an access token and a refresh token for one device.
     *
     * @return array{access: NewAccessToken, refresh: string}
     */
    public static function issuePair(User $user, ?string $deviceName, ?string $familyId = null): array
    {
        $deviceName ??= 'mobile';

        $access = $user->createToken($deviceName, ['*'], now()->addMinutes((int) config('sanctum.expiration')));

        $secret = Str::random(64);
        $refresh = static::create([
            'user_id' => $user->id,
            'family_id' => $familyId ?? (string) Str::uuid(),
            'personal_access_token_id' => $access->accessToken->getKey(),
            'token_hash' => hash('sha256', $secret),
            'device_name' => $deviceName,
            'expires_at' => now()->addDays((int) config('sanctum.refresh_ttl_days')),
        ]);

        return ['access' => $access, 'refresh' => $refresh->id.'|'.$secret];
    }

    /** The stored token the plain-text value names, whatever its state; null if the secret is wrong. */
    public static function findByPlainText(string $plainText): ?self
    {
        if (! str_contains($plainText, '|')) {
            return null;
        }

        [$id, $secret] = explode('|', $plainText, 2);

        if (! Str::isUuid($id)) {
            return null;
        }

        $token = static::find($id);

        return $token !== null && hash_equals($token->token_hash, hash('sha256', $secret)) ? $token : null;
    }

    /**
     * Use this token up: revoke it, and drop its access token, only if it is
     * still unused and unexpired. One conditional update, so of two requests
     * sending the same token at once, exactly one wins.
     */
    public function claim(): bool
    {
        $claimed = static::whereKey($this->getKey())
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->update(['revoked_at' => now()]) === 1;

        if ($claimed && $this->personal_access_token_id !== null) {
            PersonalAccessToken::whereKey($this->personal_access_token_id)->delete();
        }

        return $claimed;
    }

    /** Revoke this token and drop the access token issued with it. */
    public function revoke(): void
    {
        $this->forceFill(['revoked_at' => now()])->save();

        if ($this->personal_access_token_id !== null) {
            PersonalAccessToken::whereKey($this->personal_access_token_id)->delete();
        }
    }

    /** Revoke every token from this sign-in, and their access tokens. */
    public function revokeFamily(): void
    {
        $family = static::where('family_id', $this->family_id);

        PersonalAccessToken::whereIn('id', (clone $family)->whereNotNull('personal_access_token_id')->select('personal_access_token_id'))->delete();
        $family->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }

    /** Expired tokens can no longer be used or replayed, so they are kept a week at most. */
    public function prunable(): Builder
    {
        return static::where('expires_at', '<', now()->subWeek());
    }
}
