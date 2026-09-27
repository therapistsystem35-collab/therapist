<?php

declare(strict_types=1);

namespace App\Domains\Exports\Support;

/**
 * Soft bounds for full patient-record PDF hydration (queue workers).
 * Oversized histories truncate fail-soft — export still succeeds.
 */
final class PatientRecordExportLimits
{
    public const int MAX_CASES = 50;

    public const int MAX_SESSIONS_PER_CASE = 100;

    public const int MAX_FORM_ENTRIES_PER_CASE = 50;

    public const int MAX_DOCUMENTS_PER_CASE = 50;

    public const int MAX_FORM_ENTRIES_NOTES = 100;

    public const int MAX_HISTORY_ROWS = 200;
}
