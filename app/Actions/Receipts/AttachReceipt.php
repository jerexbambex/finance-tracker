<?php

namespace App\Actions\Receipts;

use App\Models\Transaction;
use Illuminate\Http\UploadedFile;

/**
 * Puts a receipt on a transaction that's already recorded, replacing any it
 * had. The caller has looked the transaction up through the user.
 */
class AttachReceipt
{
    public function handle(Transaction $transaction, UploadedFile $receipt): Transaction
    {
        $transaction->clearMediaCollection('receipts');
        $transaction->addMedia($receipt)->toMediaCollection('receipts');

        return $transaction->load('media');
    }
}
