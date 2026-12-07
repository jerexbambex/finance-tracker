<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One paid PDF statement read: what plan limits and spending caps count.
 * See App\Services\Statements\AiUsage.
 */
class StatementRead extends Model
{
    use HasUuids;

    public const PENDING = 'pending';

    public const DONE = 'done';

    public const FAILED = 'failed';

    protected $fillable = ['user_id', 'status', 'model', 'pages', 'input_tokens', 'output_tokens', 'cost_micros'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
