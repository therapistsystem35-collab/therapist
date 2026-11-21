<?php

declare(strict_types=1);

namespace App\Domains\PublicIntake\TherapistLeads\Exceptions;

use Exception;

/**
 * The lead file was refused as a whole. The message is safe to show to the admin.
 */
final class TherapistLeadImportException extends Exception
{
    public static function unreadable(): self
    {
        return new self('The file could not be read. Upload the .xlsx workbook exported from the lead sheet.');
    }

    public static function tooLarge(int $maxKb): self
    {
        return new self(sprintf('The file is larger than %d KB.', $maxKb));
    }

    public static function sheetMissing(string $sheet): self
    {
        return new self(sprintf('The workbook has no sheet named "%s".', $sheet));
    }

    public static function noLeadSheet(string $preferred): self
    {
        return new self(sprintf('The workbook has no "%s" sheet and no other sheet with lead columns (Name plus Phone, WhatsApp, Instagram or Email).', $preferred));
    }

    /**
     * @param  list<string>  $names
     */
    public static function ambiguousLeadSheets(array $names): self
    {
        return new self(sprintf('The workbook has several sheets with lead columns (%s). Keep one, or name it "New leads".', implode(', ', $names)));
    }

    /**
     * @param  list<string>  $headers
     */
    public static function missingHeaders(string $sheet, array $headers): self
    {
        return new self(sprintf('The "%s" sheet is missing these columns: %s.', $sheet, implode(', ', $headers)));
    }

    public static function tooManyRows(int $maxRows): self
    {
        return new self(sprintf('The file has more than %d leads. Split it into smaller files and import each one.', $maxRows));
    }

    public static function noRows(string $sheet): self
    {
        return new self(sprintf('The "%s" sheet has no leads to import.', $sheet));
    }
}
