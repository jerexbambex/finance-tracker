<?php

namespace App\Services\Statements;

use App\Jobs\ExtractPdfStatement;
use App\Models\StatementExtraction;
use App\Models\User;
use App\Services\AiUsage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Tracks the reading of PDF statements, which runs on the queue because it
 * can take a minute or more, and makes sure each statement is paid for once.
 *
 * The import page uploads the same file for every preview and again for the
 * import itself. Finished reads are stored per user (StatementExtraction) and
 * found again by either:
 * - the file's hash: the very same file, or
 * - its content hash: the file minus what a bank changes on every download
 *   (creation date, document id, metadata), so downloading the same statement
 *   again doesn't pay for a second read.
 * While a read is running or after it fails, its status is cached under the
 * file's hash so the page can poll it.
 *
 * The PDF is kept on disk only until the job has read it.
 */
class PdfStatementImports
{
    public function __construct(
        private AiUsage $usage,
        private PageCounter $pages,
        private PdfStatementExtractor $extractor,
        private PdfSplitter $splitter,
    ) {}

    /** New PDFs a user can have read per day. Each read is a paid API call. */
    public const DAILY_LIMIT = 20;

    /** A failed read is forgotten soon, so trying the same file again retries it. */
    private const FAILURE_TTL_MINUTES = 5;

    /** Long enough for a queued job that is waiting behind others. */
    private const PROCESSING_TTL_MINUTES = 30;

    /**
     * @return array{status: 'processing'}|array{status: 'ready', rows: list<list<string>>, reconciles: ?bool, opening_balance: ?float, currency: ?string}|array{status: 'failed', error: string, reason?: ?string}
     */
    public function status(UploadedFile $file, User $user, ?string $password = null, bool $retry = false): array
    {
        $pdf = (string) file_get_contents($file->getRealPath());
        $fileHash = hash('sha256', $pdf);
        $contentHash = self::contentHash($pdf);

        if ($stored = $this->stored($user, $fileHash, $contentHash)) {
            return $stored->toResult();
        }

        $key = self::cacheKey($user->id, $fileHash);
        $cached = Cache::get($key);
        // "Try again" after a failure reads the file afresh instead of waiting for the failure to expire.
        if ($cached && $retry && $cached['status'] === 'failed') {
            Cache::forget($key);
            $cached = null;
        }
        if ($cached) {
            return $cached;
        }

        try {
            $pdf = $this->decrypted($pdf, $password);
        } catch (UnreadableStatement $e) {
            return ['status' => 'failed', 'error' => $e->getMessage(), 'reason' => $e->reason];
        }

        $limiter = "statement-pdf:{$user->id}";
        if (RateLimiter::tooManyAttempts($limiter, self::DAILY_LIMIT)) {
            return ['status' => 'failed', 'error' => 'You have reached today’s limit for reading PDF statements. Try again tomorrow, or upload a CSV or Excel export.'];
        }

        // Cache::add only succeeds once, so two quick previews can't start two jobs.
        if (! Cache::add($key, ['status' => 'processing'], now()->addMinutes(self::PROCESSING_TTL_MINUTES))) {
            return Cache::get($key) ?? ['status' => 'processing'];
        }

        // Plan limits: pages are counted locally and tokens with Anthropic's free
        // counting endpoint, so a refused read costs nothing.
        try {
            $pages = $this->pages->count($pdf);
            $tokens = $this->extractor->countTokens($pdf);
            $parts = $this->splitter->parts((string) config('services.anthropic.statement_model'), $pages, $tokens);
            $read = $this->usage->reserve($user, $pages, $tokens, $parts);
        } catch (UnreadableStatement $e) {
            Cache::forget($key);

            return ['status' => 'failed', 'error' => $e->getMessage(), 'reason' => $e->reason];
        }

        RateLimiter::hit($limiter, 86400);
        $path = 'statement-imports/'.Str::uuid().'.pdf';
        Storage::disk('local')->put($path, $pdf);
        ExtractPdfStatement::dispatch($user->id, $fileHash, $contentHash, $path, $read->id);

        return ['status' => 'processing'];
    }

    /**
     * @param  array{rows: list<list<string>>, reconciles: ?bool, opening_balance?: ?float, currency: ?string, model?: ?string, input_tokens?: ?int, output_tokens?: ?int}  $result
     */
    public static function complete(string $userId, string $fileHash, string $contentHash, array $result): void
    {
        StatementExtraction::create([
            'user_id' => $userId,
            'file_hash' => $fileHash,
            'content_hash' => $contentHash,
        ] + $result);
        Cache::forget(self::cacheKey($userId, $fileHash));
    }

    public static function fail(string $userId, string $fileHash, string $error): void
    {
        Cache::put(self::cacheKey($userId, $fileHash), ['status' => 'failed', 'error' => $error], now()->addMinutes(self::FAILURE_TTL_MINUTES));
    }

    public static function cacheKey(string $userId, string $fileHash): string
    {
        return "statement-pdf:{$userId}:{$fileHash}";
    }

    /**
     * Hash of the PDF without the parts that change each time a bank
     * generates the same statement for download. Anything else that differs,
     * such as a printed "generated at" time, makes it a different statement:
     * a missed match costs one more read, a false match would show the wrong
     * transactions, so this only removes what is known to be metadata.
     */
    public static function contentHash(string $pdf): string
    {
        $stripped = preg_replace(
            [
                '/<x:xmpmeta\b.*?<\/x:xmpmeta>/s',              // XMP metadata packet
                '/\/(CreationDate|ModDate)\s*\((?:\\\\.|[^\\\\)])*\)/', // info dictionary dates
                '/\/ID\s*\[[^\]]*\]/',                        // per-file document id
                '/\bxref\b.*?\btrailer\b/s',                    // byte offsets, which shift with the above
                '/startxref\s*\d+/',
            ],
            '',
            $pdf,
        );

        return hash('sha256', $stripped ?? $pdf);
    }

    private function stored(User $user, string $fileHash, string $contentHash): ?StatementExtraction
    {
        return StatementExtraction::where('user_id', $user->id)
            ->where(fn ($q) => $q->where('file_hash', $fileHash)->orWhere('content_hash', $contentHash))
            ->where('created_at', '>=', now()->subDays(StatementExtraction::RETENTION_DAYS))
            ->latest()
            ->first();
    }

    /**
     * Bank statements are often emailed with a password. qpdf removes it so
     * the PDF can be read; the password itself is never stored.
     *
     * @throws UnreadableStatement
     */
    private function decrypted(string $pdf, ?string $password): string
    {
        if (! str_starts_with(ltrim(substr($pdf, 0, 1024)), '%PDF')) {
            throw new UnreadableStatement('This file is not a PDF.');
        }
        if (! str_contains($pdf, '/Encrypt')) {
            return $pdf;
        }

        $qpdf = (new ExecutableFinder)->find('qpdf');
        if ($qpdf === null) {
            throw new UnreadableStatement(
                'This PDF is password-protected. Open it, save or print a copy without the password, and upload that.',
                'password_unsupported',
            );
        }

        $in = tempnam(sys_get_temp_dir(), 'stmt');
        $out = $in.'.out';
        try {
            file_put_contents($in, $pdf);
            $process = new Process([$qpdf, '--password='.($password ?? ''), '--decrypt', $in, $out]);
            $process->run();

            // 0 = done, 3 = done with warnings; anything else is a wrong or missing password.
            if (! in_array($process->getExitCode(), [0, 3], true) || ! is_file($out)) {
                throw $password === null || $password === ''
                    ? new UnreadableStatement('This PDF is password-protected. Enter its password to continue.', 'password_required')
                    : new UnreadableStatement('That password didn’t open the PDF. Check it and try again.', 'password_incorrect');
            }

            return (string) file_get_contents($out);
        } finally {
            @unlink($in);
            @unlink($out);
        }
    }
}
