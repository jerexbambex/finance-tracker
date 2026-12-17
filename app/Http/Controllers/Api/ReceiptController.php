<?php

namespace App\Http\Controllers\Api;

use App\Actions\Receipts\ScanReceipt;
use App\Services\Receipts\UnreadableReceipt;
use App\Support\Api\CamelKeys;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Reads a receipt into a transaction draft. Nothing is saved: the app shows
 * the draft, then sends it with the receipt to POST /transactions (or the
 * receipt alone to POST /transactions/{id}/receipt for a match).
 */
class ReceiptController extends ApiController
{
    public function scan(Request $request, ScanReceipt $scanner): JsonResponse
    {
        $request->validate([
            'receipt' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);

        try {
            $draft = $scanner->handle($request->user(), $request->file('receipt'));
        } catch (UnreadableReceipt $e) {
            if ($e->reason === 'busy') {
                return response()->apiError($e->getMessage(), 429);
            }

            throw $e->toValidationException();
        }

        return response()->apiSuccess(CamelKeys::apply($draft));
    }
}
