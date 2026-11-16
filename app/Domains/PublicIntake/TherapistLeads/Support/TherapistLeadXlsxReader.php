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
 * Reads the lead sheet of a lead workbook by header name.
 *
 * Sheet choice:
 * - The configured sheet (therapist_leads.import.sheet, "New leads") is read whenever the workbook
 *   has it, and it must have the Name, Phone and Instagram columns (the weekly file).
 * - Otherwise every sheet not listed in therapist_leads.import.ignored_sheets is considered, and a
 *   sheet qualifies when its header row has Name plus Phone, WhatsApp, Instagram or Email (merged
 *   exports, directory lists). Exactly one qualifying sheet is read; none or several refuse the file.
 * Sheets that are not chosen are never read for rows.
 *
 * Formulas are never evaluated: a formula cell gives its cached result, and =HYPERLINK("url", ...)
 * gives its url.
 *
 * Read-data-only mode is not used because PhpSpreadsheet drops cell hyperlinks in that mode, and
 * the Instagram, WhatsApp, Website and Email columns are often links whose display text is "Open chat"
 * (an Email link is a mailto: URL, which the normalizer reduces to the address).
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
        'email' => 'email',
        'e-mail' => 'email',
        'scout id' => 'external_id',
        'phone / fax' => 'phone',
        'phone/fax' => 'phone',
        'address' => 'address',
    ];

    /**
     * Header shown in messages => column key, required on the configured sheet. Email is optional:
     * older files have no such column.
     */
    private const array REQUIRED = [
        'Name' => 'name',
        'Phone' => 'phone',
        'Instagram' => 'instagram',
    ];

    /** A sheet other than the configured one is a lead sheet when it has name and one of these. */
    private const array CONTACT_KEYS = ['phone', 'whatsapp', 'instagram', 'email'];

    /** Columns whose hyperlink target is read in place of the display text. */
    private const array LINK_COLUMNS = ['instagram', 'whatsapp', 'website', 'email'];

    public function read(string $path): array
    {
        [$sheet, $sheetName, $columns] = $this->loadLeadSheet($path);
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

    /**
     * The sheet to read, the name used in messages and its column map.
     *
     * @return array{0: Worksheet, 1: string, 2: array<string, int>}
     */
    private function loadLeadSheet(string $path): array
    {
        $configured = (string) config('therapist_leads.import.sheet', 'New leads');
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

            $names = array_map(strval(...), $reader->listWorksheetNames($path));
            $preferred = $this->matchingName($names, $configured);

            if ($preferred !== null) {
                $reader->setLoadSheetsOnly([$preferred]);
                $sheet = $reader->load($path)->getSheetByName($preferred);

                if ($sheet === null) {
                    throw TherapistLeadImportException::sheetMissing($configured);
                }

                $columns = $this->headerColumns($sheet);
                $this->assertRequiredHeaders($columns, $configured);

                return [$sheet, $configured, $columns];
            }

            return $this->fallbackSheet($reader, $path, $names, $configured);
        } catch (TherapistLeadImportException $exception) {
            throw $exception;
        } catch (Throwable) {
            throw TherapistLeadImportException::unreadable();
        }
    }

    /**
     * The single sheet, outside the ignored ones, whose header has a name and a contact column.
     *
     * @param  list<string>  $names
     * @return array{0: Worksheet, 1: string, 2: array<string, int>}
     */
    private function fallbackSheet(Xlsx $reader, string $path, array $names, string $configured): array
    {
        $ignored = array_map(
            static fn (mixed $name): string => mb_strtolower(trim((string) $name)),
            (array) config('therapist_leads.import.ignored_sheets', ['Summary', 'Rejected by model']),
        );
        $candidates = array_values(array_filter(
            $names,
            static fn (string $name): bool => ! in_array(mb_strtolower(trim($name)), $ignored, true),
        ));

        if ($candidates === []) {
            throw TherapistLeadImportException::noLeadSheet($configured);
        }

        $reader->setLoadSheetsOnly($candidates);
        $book = $reader->load($path);
        $qualifying = [];

        foreach ($candidates as $name) {
            $sheet = $book->getSheetByName($name);

            if ($sheet === null) {
                continue;
            }

            $columns = $this->headerColumns($sheet);

            if ($this->isLeadHeader($columns)) {
                $qualifying[] = [$sheet, $name, $columns];
            }
        }

        if ($qualifying === []) {
            throw TherapistLeadImportException::noLeadSheet($configured);
        }

        if (count($qualifying) > 1) {
            throw TherapistLeadImportException::ambiguousLeadSheets(array_map(
                static fn (array $match): string => $match[1],
                $qualifying,
            ));
        }

        return $qualifying[0];
    }

    /**
     * @param  list<string>  $names
     */
    private function matchingName(array $names, string $wanted): ?string
    {
        foreach ($names as $name) {
            if (mb_strtolower(trim($name)) === mb_strtolower(trim($wanted))) {
                return $name;
            }
        }

        return null;
    }

    /**
     * Header row mapped through COLUMNS; the first column wins when a key repeats.
     *
     * @return array<string, int> column key => 1-based column index
     */
    private function headerColumns(Worksheet $sheet): array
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

        return $columns;
    }

    /**
     * @param  array<string, int>  $columns
     */
    private function assertRequiredHeaders(array $columns, string $sheetName): void
    {
        $missing = [];

        foreach (self::REQUIRED as $label => $key) {
            if (! isset($columns[$key])) {
                $missing[] = $label;
            }
        }

        if ($missing !== []) {
            throw TherapistLeadImportException::missingHeaders($sheetName, $missing);
        }
    }

    /**
     * @param  array<string, int>  $columns
     */
    private function isLeadHeader(array $columns): bool
    {
        if (! isset($columns['name'])) {
            return false;
        }

        foreach (self::CONTACT_KEYS as $key) {
            if (isset($columns[$key])) {
                return true;
            }
        }

        return false;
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
