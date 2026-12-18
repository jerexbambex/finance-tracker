<?php

namespace App\Actions\Receipts;

use App\Models\Transaction;
use App\Support\ReceiptUpload;
use Illuminate\Http\UploadedFile;

/**
 * Puts a receipt on a transaction that's already recorded, replacing any it
 * had. The caller has looked the transaction up through the user.
 *
 * The collection holds a single file, so the old receipt is removed only
 * once the new one is stored: a failed upload keeps it.
 */
class AttachReceipt
{
    public function handle(Transaction $transaction, UploadedFile $receipt): Transaction
    {
        $transaction->addMedia($receipt)
            ->usingFileName(ReceiptUpload::fileName($receipt))
            ->toMediaCollection('receipts');

        return $transaction->load('media');
    }
}
