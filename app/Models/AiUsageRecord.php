<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One model call: which feature made it, the tokens it used and what it cost.
 * An extra call (the stronger model reading a receipt again) is costed like
 * any other, but isn't another use of the feature. See App\Services\AiUsage.
 */
class AiUsageRecord extends Model
{
    use HasUuids;

    public const STATEMENT = 'statement';

    public const ASSISTANT = 'assistant';

    public const INSIGHTS = 'insights';

    public const RECEIPT = 'receipt';

    public const FEATURES = [self::STATEMENT => 'PDF statements', self::ASSISTANT => 'Assistant', self::INSIGHTS => 'Spending insights', self::RECEIPT => 'Receipt scans'];

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'feature', 'extra_call', 'model', 'input_tokens', 'output_tokens', 'cache_read_tokens', 'cache_write_tokens', 'cost_micros'];

    protected $casts = ['extra_call' => 'boolean'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
