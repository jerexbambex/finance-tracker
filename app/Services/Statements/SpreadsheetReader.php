<?php

namespace App\Services\Statements;

use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use Throwable;

/**
 * Reads an Excel statement (.xlsx, .xls, .ods) into the same rows of strings
 * the CSV reader produces.
 *
 * IOFactory picks the reader from the file's contents rather than its name,
 * which matters: several banks' ".xls" downloads are really HTML tables.
 *
 * Date cells are written as YYYY-MM-DD so the parser never has to guess a day
 * or month order the spreadsheet already knew. Numbers are written raw, without
 * the sheet's thousands separators or currency symbols.
 */
class SpreadsheetReader
{
    private const READERS = [IOFactory::READER_XLSX, IOFactory::READER_XLS, IOFactory::READER_ODS, IOFactory::READER_HTML];

    /**
     * @return list<list<string>>
     *
     * @throws UnreadableStatement
     */
    public function read(string $path): array
    {
        try {
            // Without a list, IOFactory falls back to reading anything as CSV.
            $sheet = IOFactory::load($path, 0, self::READERS)->getActiveSheet();
        } catch (Throwable) {
            throw new UnreadableStatement('Could not open this spreadsheet. Try exporting it from your bank again, or save it as CSV.');
        }

        $rows = [];
        foreach ($sheet->getRowIterator() as $row) {
            $cells = [];
            foreach ($row->getCellIterator() as $cell) {
                $cells[] = $this->value($cell);
            }
            // Trailing empty cells come from formatting, not data.
            while ($cells !== [] && end($cells) === '') {
                array_pop($cells);
            }
            if ($cells !== []) {
                $rows[] = $cells;
            }
        }

        return $rows;
    }

    private function value(Cell $cell): string
    {
        try {
            $value = $cell->getCalculatedValue();
        } catch (Throwable) {
            $value = $cell->getValue();
        }

        if ($value === null) {
            return '';
        }

        if (is_numeric($value) && Date::isDateTime($cell)) {
            return Date::excelToDateTimeObject((float) $value)->format('Y-m-d');
        }

        if (is_float($value)) {
            // Avoid "4.5E-5" and float noise like 4499.999999999.
            return rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');
        }

        return trim((string) $value);
    }
}
