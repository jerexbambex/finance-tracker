<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\Statements\StatementOptionsRequest;
use App\Services\Statements\StatementImport;
use App\Services\Statements\StatementReader;
use App\Services\Statements\StatementUploads;
use App\Support\Api\CamelKeys;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * Bank statement import: upload once, preview (polling while a PDF is
 * read), then import into an account. Same reader, parser and rules as the
 * web import page.
 */
class StatementController extends ApiController
{
    public function __construct(private StatementUploads $uploads, private StatementImport $statements) {}

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            // By extension, not sniffed type: some banks' ".xls" files are HTML
            // and CSVs sniff as plain text. The readers check the contents.
            'file' => ['required', 'file', 'extensions:'.implode(',', StatementReader::EXTENSIONS), 'max:7680'], // 7.5 MB, under SonarCloud's 8,000,000-byte limit
        ]);

        $id = $this->uploads->store($request->user(), $request->file('file'));

        return response()->apiSuccess([
            'statementId' => $id,
            'fileName' => $request->file('file')->getClientOriginalName(),
            'expiresAt' => now()->addHours(StatementUploads::KEEP_HOURS)->toIso8601String(),
        ], status: 201);
    }

    /** 202 { status: processing } while a PDF is read; send again until it's ready. */
    public function preview(StatementOptionsRequest $request, string $statement): JsonResponse
    {
        $user = $request->user();

        $preview = $this->statements->preview(
            $user,
            $this->file($request, $statement),
            $request->validated('accountId') ? $user->accounts()->findOrFail($request->validated('accountId')) : null,
            $request->options(),
        );

        return response()->apiSuccess(CamelKeys::apply($preview), status: $preview['status'] === 'processing' ? 202 : 200);
    }

    /** Imports the rows into the account, then deletes the upload. */
    public function import(StatementOptionsRequest $request, string $statement): JsonResponse
    {
        $user = $request->user();

        $result = $this->statements->import($user, $this->file($request, $statement), $user->accounts()->findOrFail($request->validated('accountId')), $request->options());

        if ($result['status'] === 'processing') {
            return response()->apiSuccess(['status' => 'processing'], 'This statement is still being read. Preview it until it is ready, then import.', 202);
        }

        $this->uploads->delete($user, $statement);

        return response()->apiSuccess(CamelKeys::apply([
            ...$result,
            'errors' => array_slice($result['errors'], 0, 50),
            'errorCount' => count($result['errors']),
        ]));
    }

    public function destroy(Request $request, string $statement): JsonResponse
    {
        $this->file($request, $statement);
        $this->uploads->delete($request->user(), $statement);

        return response()->apiSuccess(message: 'Statement deleted.');
    }

    private function file(Request $request, string $statement): UploadedFile
    {
        return $this->uploads->find($request->user(), $statement) ?? abort(404);
    }
}
