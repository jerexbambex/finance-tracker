<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A phone that logs in to the app with the account's PIN alone. The app keeps
 * a random token and only its SHA-256 hash is stored. Any other phone gets a
 * code first, so a PIN can't be guessed from anywhere else, and nobody can
 * lock someone out by guessing theirs.
 */
class TrustedDevice extends Model
{
    use HasUuids;

    /** Phones one account keeps: past this, the longest unused goes. */
    public const MAX_PER_USER = 10;

    protected $fillable = [
        'user_id',
        'token_hash',
        'name',
        'family_id',
        'last_used_at',
    ];

    protected function casts(): array
    {
        return [
            'last_used_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Trusts a phone for $user. Returns the token the app keeps, shown only this once. */
    public static function issue(User $user, ?string $name, ?string $familyId = null): string
    {
        $token = Str::random(64);

        static::create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $token),
            'name' => $name,
            'family_id' => $familyId,
            'last_used_at' => now(),
        ]);

        static::where('user_id', $user->id)
            ->orderByDesc('last_used_at')
            ->get()
            ->slice(self::MAX_PER_USER)
            ->each->delete();

        return $token;
    }

    /** The phone $token trusts for $user, if it is one. */
    public static function findFor(User $user, ?string $token): ?self
    {
        if ($token === null || $token === '') {
            return null;
        }

        return static::where('user_id', $user->id)
            ->where('token_hash', hash('sha256', $token))
            ->first();
    }

    /** Stops $user's phones logging in with the PIN alone, except the one signed in as $keepFamily. */
    public static function forget(User $user, ?string $keepFamily = null): void
    {
        static::where('user_id', $user->id)
            ->when($keepFamily, fn ($query) => $query->where(fn ($query) => $query->whereNull('family_id')->orWhere('family_id', '!=', $keepFamily)))
            ->delete();
    }
}
