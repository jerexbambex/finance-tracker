<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One message to the finance assistant, counted for the plan's message
 * allowance. Its cost is in AiUsageRecord.
 */
class ChatTurn extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'run_id'];
}
