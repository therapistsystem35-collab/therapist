<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Support;

use App\Domains\PublicIntake\TherapistLeads\DTO\TherapistLeadImportRawRowData;
use App\Domains\PublicIntake\TherapistLeads\Exceptions\TherapistLeadImportException;
use App\Domains\PublicIntake\TherapistLeads\Interface\Support\ITherapistLeadImportReader;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/**
 * Reads the lead sheet of the weekly workbook by header name. Only the configured sheet is
 * loaded; other sheets are never parsed. Formulas are never evaluated: a formula cell gives its
 * cached result, and =HYPERLINK("url", ...) gives its url.
 *
 * Read-data-only mode is not used because PhpSpreadsheet drops cell hyperlinks in that mode, and
 * the Instagram, WhatsApp and Website columns are often links whose display text is "Open chat".
 * Every cell is treated as untrusted text: cast to string, control characters removed, trimmed
 * and cut to therapist_leads.import.cell_max_length.
 */
final class TherapistLeadXlsxReader implements ITherapistLeadImportReader
{
    /** Header text (lowercase) => column key. */
    public const array COLUMNS = [
        'id' => 'external_id',
        'name' => 'name',
        'type' => 'type',
        'city' => 'city',
        'region' => 'region',
        'phone' => 'phone',
        'whatsapp' => 'whatsapp',
        'instagram' => 'instagram',
        'website' => 'website',
        'source' => 'source',
        'found' => 'found',
        'status' => 'status',
        'notes' => 'notes',
        'followers' => 'followers',
    ];

    /** Header shown in messages => column key. */
    private const array REQUIRED = [
        'Name' => 'name',
        'Phone' => 'phone',
        'Instagram' => 'instagram',
    ];

    /** Columns whose hyperlink target is read in place of the display text. */
    private const array LINK_COLUMNS = ['instagram', 'whatsapp', 'website'];

    public function read(string $path): array
    {
        $sheetName = (string) config('therapist_leads.import.sheet', 'New leads');
        $sheet = $this->loadSheet($path, $sheetName);
        $columns = $this->mapHeaders($sheet, $sheetName);
        $maxRows = max(1, (int) config('therapist_leads.import.max_rows', 2000));
        $highestRow = $sheet->getHighestDataRow();
        $rows = [];

        for ($rowNumber = 2; $rowNumber <= $highestRow; $rowNumber++) {
            $cells = [];
            $hasValue = false;

            foreach ($columns as $key => $columnIndex) {
                $value = $this->cellText($sheet, $columnIndex, $rowNumber, in_array($key, self::LINK_COLUMNS, true));
                $cells[$key] = $value;
                $hasValue = $hasValue || $value !== null;
            }

            if (! $hasValue) {
                continue;
            }

            if (count($rows) >= $maxRows) {
                throw TherapistLeadImportException::tooManyRows($maxRows);
            }

            $rows[] = new TherapistLeadImportRawRowData($rowNumber, $cells);
        }

        if ($rows === []) {
            throw TherapistLeadImportException::noRows($sheetName);
        }

        return $rows;
    }

    private function loadSheet(string $path, string $sheetName): Worksheet
    {
        $reader = new Xlsx;

        try {
            if (! is_file($path)) {
                throw TherapistLeadImportException::unreadable();
            }

            $maxKb = max(1, (int) config('therapist_leads.import.max_file_kb', 5120));

            if ((int) filesize($path) > $maxKb * 1024) {
                throw TherapistLeadImportException::tooLarge($maxKb);
            }

            if (! $reader->canRead($path)) {
                throw TherapistLeadImportException::unreadable();
            }

            $actualName = null;

            foreach ($reader->listWorksheetNames($path) as $name) {
                if (mb_strtolower(trim((string) $name)) === mb_strtolower(trim($sheetName))) {
                    $actualName = (string) $name;

                    break;
                }
            }

            if ($actualName === null) {
                throw TherapistLeadImportException::sheetMissing($sheetName);
            }

            $reader->setLoadSheetsOnly([$actualName]);
            $sheet = $reader->load($path)->getSheetByName($actualName);
        } catch (TherapistLeadImportException $exception) {
            throw $exception;
        } catch (Throwable) {
            throw TherapistLeadImportException::unreadable();
        }

        if ($sheet === null) {
            throw TherapistLeadImportException::sheetMissing($sheetName);
        }

        return $sheet;
    }

    /**
     * @return array<string, int> column key => 1-based column index
     */
    private function mapHeaders(Worksheet $sheet, string $sheetName): array
    {
        $highestColumn = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());
        $columns = [];

        for ($columnIndex = 1; $columnIndex <= $highestColumn; $columnIndex++) {
            $header = mb_strtolower((string) $this->cellText($sheet, $columnIndex, 1, false));
            $key = self::COLUMNS[$header] ?? null;

            if ($key !== null && ! isset($columns[$key])) {
                $columns[$key] = $columnIndex;
            }
        }

        $missing = [];

        foreach (self::REQUIRED as $label => $key) {
            if (! isset($columns[$key])) {
                $missing[] = $label;
            }
        }

        if ($missing !== []) {
            throw TherapistLeadImportException::missingHeaders($sheetName, $missing);
        }

        return $columns;
    }

    private function cellText(Worksheet $sheet, int $columnIndex, int $rowNumber, bool $preferLink): ?string
    {
        $coordinate = Coordinate::stringFromColumnIndex($columnIndex).$rowNumber;

        if (! $sheet->cellExists($coordinate)) {
            return null;
        }

        $cell = $sheet->getCell($coordinate);

        if ($preferLink && $cell->hasHyperlink()) {
            $url = $this->clean($cell->getHyperlink()->getUrl());

            if ($url !== null) {
                return $url;
            }
        }

        return $this->clean($this->rawValue($cell, $preferLink));
    }

    private function rawValue(Cell $cell, bool $preferLink): mixed
    {
        $value = $cell->getValue();

        if ($value instanceof RichText) {
            return $value->getPlainText();
        }

        if (is_string($value) && str_starts_with($value, '=')) {
            if ($preferLink && preg_match('/^=\s*HYPERLINK\(\s*"([^"]*)"/i', $value, $matches) === 1) {
                return $matches[1];
            }

            return $cell->getOldCalculatedValue();
        }

        return $value;
    }

    private function clean(mixed $value): ?string
    {
        if ($value === null || is_array($value) || is_object($value)) {
            return null;
        }

        if (is_bool($value)) {
            return $value ? 'TRUE' : 'FALSE';
        }

        if (is_float($value) && is_finite($value) && floor($value) === $value && abs($value) < 1e15) {
            $value = (string) (int) $value;
        }

        $text = (string) $value;

        if (! mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        }

        $text = trim((string) preg_replace('/[\x{0000}-\x{001F}\x{007F}-\x{009F}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]+/u', ' ', $text));
        $text = trim((string) preg_replace('/ {2,}/', ' ', $text));

        if ($text === '') {
            return null;
        }

        $maxLength = max(1, (int) config('therapist_leads.import.cell_max_length', 500));

        return mb_substr($text, 0, $maxLength);
    }
}
