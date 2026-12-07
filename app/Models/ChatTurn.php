<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One message to the finance assistant and what answering it cost.
 * See App\Services\Statements\AiUsage.
 */
class ChatTurn extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'model', 'input_tokens', 'output_tokens', 'cost_micros'];
}
