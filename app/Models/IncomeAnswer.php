<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * What the user said money from a sender is, so it isn't asked again. The
 * sender is a key made by App\Services\Income\MoneyInSender.
 */
class IncomeAnswer extends Model
{
    use HasUuids;

    /** Income, or why it isn't: the kinds of neutral transaction a user can choose. */
    public const ANSWERS = ['income', ...Transaction::NEUTRAL_KINDS];

    protected $fillable = ['user_id', 'sender', 'answer'];
}
