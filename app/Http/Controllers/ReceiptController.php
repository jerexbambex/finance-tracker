<?php

namespace App\Http\Controllers;

use App\Actions\Receipts\ScanReceipt;
use App\Services\Receipts\UnreadableReceipt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Scan receipt" on the add-transaction form: reads the receipt and answers
 * the draft as JSON, which the form fills itself from. Same action as the
 * API's POST /receipts/scan.
 */
class ReceiptController extends Controller
{
    public function scan(Request $request, ScanReceipt $scanner): JsonResponse
    {
        $request->validate([
            'receipt' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);

        try {
            return response()->json(['draft' => $scanner->handle($request->user(), $request->file('receipt'))]);
        } catch (UnreadableReceipt $e) {
            if ($e->reason === 'busy') {
                return response()->json(['message' => $e->getMessage()], 429);
            }

            throw $e->toValidationException();
        }
    }
}
