<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Support;

/**
 * Soft bounds for interactive patient-portal case detail hydration.
 * Same spirit as CaseReportExportLimits — newest first, not full history.
 */
final class PortalCaseDetailLimits
{
    public const int MAX_SESSIONS = 100;

    /**
     * Columns for session list + pain chart. Omits encrypted bulk text
     * (`notes` / `feedback` / `treatment`); those load only for the exercises modal.
     *
     * @var list<string>
     */
    public const array SESSION_LIST_COLUMNS = [
        'id',
        'injury_id',
        'therapist_id',
        'session_date',
        'duration_minutes',
        'pain_level_before',
        'pain_level_after',
        'progression_evaluation',
        'created_at',
        'updated_at',
    ];
}
