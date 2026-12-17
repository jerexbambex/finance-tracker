<?php

namespace App\Services\Statements;

use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Cuts a long PDF statement into parts of whole pages, so no request goes
 * past the size where the model charges more for all of it
 * (services.anthropic.long_prompt_prices). Models without such a price, and
 * statements under it, are read whole.
 *
 * The cutting is done by qpdf, which also opens password-protected PDFs.
 * Where it isn't installed a long statement is read whole, at the long price.
 */
class PdfSplitter
{
    /**
     * How much of the price step the pages may fill. The rest is for what the
     * token count leaves out: the user's categories, the output format and
     * the rows carried over from the part before.
     */
    private const FILL = 0.8;

    /**
     * The most tokens one page is likely to take: up to 4,784 for its image
     * and about 3,000 for its text. Used when tokens can't be counted.
     */
    private const MAX_PAGE_TOKENS = 8000;

    /** How many parts a statement will be read in, to price the read before it starts. */
    public function parts(string $model, ?int $pages, ?int $tokens): int
    {
        $limit = $this->limit($model);
        $tokens ??= ($pages ?? 0) * self::MAX_PAGE_TOKENS;

        if ($limit === null || $pages === 1 || $tokens <= $limit) {
            return 1;
        }
        if ($this->qpdf() === null) {
            Log::warning('A long PDF statement is being read whole, at the long-prompt price. Install qpdf to have it read in parts.');

            return 1;
        }

        return (int) ceil($tokens / $limit);
    }

    /**
     * @param  callable(string): ?int  $countTokens
     * @return non-empty-list<string> PDFs, in page order; just the one given when it needn't or can't be cut
     */
    public function split(string $model, string $pdf, callable $countTokens): array
    {
        $limit = $this->limit($model);
        if ($limit === null || $this->qpdf() === null) {
            return [$pdf];
        }

        $file = tempnam(sys_get_temp_dir(), 'stmt');
        try {
            file_put_contents($file, $pdf);

            return $this->cut($file, 1, $this->pageCount($file), $pdf, $limit, $countTokens);
        } catch (Throwable $e) {
            // A PDF qpdf can't cut can still be read whole.
            report($e);

            return [$pdf];
        } finally {
            @unlink($file);
        }
    }

    /**
     * Cuts evenly by pages, then checks each part: pages aren't equally dense.
     *
     * @param  callable(string): ?int  $countTokens
     * @return non-empty-list<string>
     */
    private function cut(string $file, int $first, int $last, string $pdf, int $limit, callable $countTokens): array
    {
        $pages = $last - $first + 1;
        if ($pages < 2 || $pages * self::MAX_PAGE_TOKENS <= $limit) {
            return [$pdf];
        }

        $tokens = $countTokens($pdf) ?? $pages * self::MAX_PAGE_TOKENS;
        if ($tokens <= $limit) {
            return [$pdf];
        }

        $size = (int) ceil($pages / min($pages, (int) ceil($tokens / $limit)));
        $parts = [];
        for ($from = $first; $from <= $last; $from += $size) {
            $to = min($last, $from + $size - 1);
            array_push($parts, ...$this->cut($file, $from, $to, $this->pages($file, $from, $to), $limit, $countTokens));
        }

        return $parts;
    }

    /** The most tokens of PDF to send $model at once; null when its price doesn't depend on it. */
    private function limit(string $model): ?int
    {
        $bare = preg_replace('/^anthropic\./', '', $model);
        $step = config('services.anthropic.long_prompt_prices', [])[$bare][0] ?? null;

        return $step === null ? null : (int) ($step * self::FILL);
    }

    protected function qpdf(): ?string
    {
        return (new ExecutableFinder)->find('qpdf');
    }

    protected function pageCount(string $file): int
    {
        return (int) $this->run(['--show-npages', $file]);
    }

    /** The given pages of $file as a PDF of their own. */
    protected function pages(string $file, int $from, int $to): string
    {
        $out = "{$file}.{$from}-{$to}";
        try {
            $this->run([$file, '--pages', '.', "{$from}-{$to}", '--', $out]);

            return (string) file_get_contents($out);
        } finally {
            @unlink($out);
        }
    }

    /** @param  list<string>  $arguments */
    private function run(array $arguments): string
    {
        $process = new Process([(string) $this->qpdf(), ...$arguments]);
        $process->run();

        // 0 = done, 3 = done with warnings.
        if (! in_array($process->getExitCode(), [0, 3], true)) {
            throw new RuntimeException('qpdf could not split a statement: '.trim($process->getErrorOutput()));
        }

        return $process->getOutput();
    }
}
