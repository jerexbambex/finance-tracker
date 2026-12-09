<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The transactions Claude read from one of a user's PDF statements.
 *
 * Kept for RETENTION_DAYS so that uploading the same statement again (to
 * re-preview, import into another account, or after re-downloading it from
 * the bank) costs nothing. Rows are encrypted at rest.
 */
class StatementExtraction extends Model
{
    use HasUuids, MassPrunable;

    public const RETENTION_DAYS = 30;

    protected $fillable = [
        'user_id', 'file_hash', 'content_hash', 'rows', 'reconciles', 'opening_balance', 'currency',
        'model', 'input_tokens', 'output_tokens',
    ];

    protected function casts(): array
    {
        return [
            'rows' => 'encrypted:array',
            'reconciles' => 'boolean',
            'opening_balance' => 'encrypted',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(self::RETENTION_DAYS));
    }

    /**
     * @return array{status: 'ready', rows: list<list<string>>, reconciles: ?bool, opening_balance: ?float, currency: ?string}
     */
    public function toResult(): array
    {
        return [
            'status' => 'ready',
            'rows' => $this->rows,
            'reconciles' => $this->reconciles,
            'opening_balance' => is_numeric($this->opening_balance) ? (float) $this->opening_balance : null,
            'currency' => $this->currency,
        ];
    }
}
