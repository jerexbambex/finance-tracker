<?php

namespace App\Services\Statements;

use App\Models\User;
use App\Services\CsvTransactionParser;
use Illuminate\Http\UploadedFile;

/**
 * Turns an uploaded statement of any supported kind into rows for
 * CsvTransactionParser: CSV, Excel, or PDF (read by Claude on the queue).
 *
 * For CSV and Excel the bank's preamble (account details, statement period,
 * opening balance) is dropped so the table's header row comes first.
 */
class StatementReader
{
    public const EXTENSIONS = ['csv', 'txt', 'tsv', 'xlsx', 'xls', 'ods', 'pdf'];

    public function __construct(
        private CsvTransactionParser $parser,
        private SpreadsheetReader $spreadsheets,
        private PdfStatementImports $pdfs,
    ) {}

    /**
     * @return array{status: 'processing'}
     *                                     |array{status: 'ready', source: 'csv'|'spreadsheet'|'pdf', rows: list<list<string>>, skipped: int, reconciles?: ?bool, opening_balance?: ?float, currency?: ?string}
     *
     * @throws UnreadableStatement
     */
    public function read(UploadedFile $file, User $user, ?string $password = null, bool $retry = false): array
    {
        $source = match (strtolower($file->getClientOriginalExtension())) {
            'pdf' => 'pdf',
            'xlsx', 'xls', 'ods' => 'spreadsheet',
            default => 'csv',
        };

        if ($source === 'pdf') {
            $result = $this->pdfs->status($file, $user, $password, $retry);

            return match ($result['status']) {
                'processing' => $result,
                'failed' => throw new UnreadableStatement($result['error'], $result['reason'] ?? null),
                'ready' => ['status' => 'ready', 'source' => 'pdf', 'rows' => $result['rows'], 'skipped' => 0, 'reconciles' => $result['reconciles'], 'opening_balance' => $result['opening_balance'] ?? null, 'currency' => $result['currency']],
            };
        }

        $rows = $source === 'spreadsheet'
            ? $this->spreadsheets->read($file->getRealPath())
            : $this->parser->read($file->getRealPath());

        $skipped = $this->parser->locateHeader($rows);

        return ['status' => 'ready', 'source' => $source, 'rows' => array_slice($rows, $skipped), 'skipped' => $skipped];
    }
}
