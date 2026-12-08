<?php

namespace App\Http\Controllers\Api;

use App\Services\BackupRestorer;
use App\Support\Api\CamelKeys;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Restores a Penniepal backup (the file from GET /exports/all-data) into
 * the user's account. Only what isn't already there is added, so restoring
 * the same file twice changes nothing.
 */
class BackupController extends ApiController
{
    public function restore(Request $request, BackupRestorer $restorer): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:json', 'max:51200']]);

        $data = json_decode((string) file_get_contents($request->file('file')->getRealPath()), true);

        if (! is_array($data) || ! isset($data['exported_at'])) {
            throw ValidationException::withMessages(['file' => 'Invalid backup file format.']);
        }

        return response()->apiSuccess(['restored' => CamelKeys::apply($restorer->restore($request->user(), $data))]);
    }
}
