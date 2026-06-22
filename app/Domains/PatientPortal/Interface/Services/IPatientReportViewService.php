<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Interface\Services;

use Barryvdh\DomPDF\PDF as DomPdf;

interface IPatientReportViewService
{
    /**
     * Authorize the authenticated patient and return the case report PDF for inline viewing.
     *
     * @return array{pdf: DomPdf, filename: string}
     */
    public function getCaseReportForViewing(int $injuryId, int $userId): array;

    /**
     * Authorize the authenticated patient and return the session report PDF for inline viewing.
     *
     * @return array{pdf: DomPdf, filename: string}
     */
    public function getSessionReportForViewing(int $sessionId, int $userId): array;
}
