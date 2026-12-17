<?php

namespace App\Jobs;

use App\Models\Category;
use App\Models\StatementRead;
use App\Models\User;
use App\Services\AiUsage;
use App\Services\Statements\PdfStatementExtractor;
use App\Services\Statements\PdfStatementImports;
use App\Services\Statements\UnreadableStatement;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Reads a PDF statement uploaded on the import page and caches its rows
 * under the key the page polls. See PdfStatementImports.
 */
class ExtractPdfStatement implements ShouldQueue
{
    use Queueable;

    /** One attempt: each one is a paid API call, and the user can just retry. */
    public int $tries = 1;

    /** A long statement can take several minutes to read. */
    public int $timeout = 600;

    public function __construct(
        public string $userId,
        public string $fileHash,
        public string $contentHash,
        public string $path,
        public ?string $readId = null,
    ) {}

    public function handle(PdfStatementExtractor $extractor, AiUsage $usage): void
    {
        $read = $this->readId ? StatementRead::find($this->readId) : null;

        try {
            $pdf = Storage::disk('local')->get($this->path);
            $user = User::find($this->userId);
            if ($pdf === null || $user === null) {
                $read && $usage->release($read);
                PdfStatementImports::fail($this->userId, $this->fileHash, 'The upload expired before it could be read. Please upload it again.');

                return;
            }

            $result = $extractor->extract($pdf, $this->categoryNames($user), $read ? fn (array $call) => $usage->noteCall($read, $call) : null);
            if ($read) {
                $usage->settle($read, $result['reads'] ?? [[
                    'model' => $result['model'] ?? $read->model,
                    'input_tokens' => $result['input_tokens'] ?? $read->input_tokens,
                    'output_tokens' => $result['output_tokens'] ?? $read->output_tokens,
                ]]);
            }
            Log::info('Statement PDF read', [
                'user_id' => $this->userId,
                'model' => $result['model'] ?? null,
                'input_tokens' => $result['input_tokens'] ?? null,
                'output_tokens' => $result['output_tokens'] ?? null,
                'calls' => count($result['reads'] ?? [1]),
                'rows' => count($result['rows']) - 1,
            ]);
            PdfStatementImports::complete($this->userId, $this->fileHash, $this->contentHash, $result);
        } catch (UnreadableStatement $e) {
            // Claude answered, so the read was paid for even though it gave no rows.
            $read && $usage->charge($read, $e->reads);
            PdfStatementImports::fail($this->userId, $this->fileHash, $e->getMessage());
        } finally {
            Storage::disk('local')->delete($this->path);
        }
    }

    public function failed(Throwable $e): void
    {
        Log::error('ExtractPdfStatement failed: '.$e->getMessage());
        // API and connection errors aren't billed, so the read is given back. But if
        // the job was stopped part way, the calls it had finished were paid for.
        if ($this->readId && ($read = StatementRead::find($this->readId))) {
            app(AiUsage::class)->abandon($read);
        }
        Storage::disk('local')->delete($this->path);
        PdfStatementImports::fail($this->userId, $this->fileHash, 'We couldn’t read this PDF just now. Please try again in a few minutes.');
    }

    /**
     * The categories the user can file a transaction under: their own and the
     * app's defaults, active only.
     *
     * @return array{expense: list<string>, income: list<string>}
     */
    private function categoryNames(User $user): array
    {
        $names = Category::where(fn ($q) => $q->where('user_id', $user->id)->orWhereNull('user_id'))
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['name', 'type']);

        return [
            'expense' => $names->where('type', 'expense')->pluck('name')->unique()->values()->all(),
            'income' => $names->where('type', 'income')->pluck('name')->unique()->values()->all(),
        ];
    }
}
