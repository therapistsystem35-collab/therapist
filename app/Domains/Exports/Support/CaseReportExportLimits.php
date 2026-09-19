<?php

declare(strict_types=1);

namespace App\Domains\Exports\Support;

/**
 * Bounds for single-case PDF hydration (request path + queue workers).
 */
final class CaseReportExportLimits
{
    public const int MAX_SESSIONS = 100;

    public const int MAX_FORM_ENTRIES = 50;
}
