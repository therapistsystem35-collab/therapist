<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Services;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\PatientPortal\Actions\RenderPatientCaseReportAction;
use App\Domains\PatientPortal\Actions\RenderPatientSessionReportAction;

final class PatientReportViewService
{
    public function __construct(
        private readonly PatientRecordAccessGuard $access,
        private readonly AuditLogService $auditLogService,
        private readonly RenderPatientCaseReportAction $renderCaseReport,
        private readonly RenderPatientSessionReportAction $renderSessionReport,
    ) {}

    public function getCaseReportForViewing(int $injuryId, int $userId): array
    {
        [$injury] = $this->access->case($userId, $injuryId, closedOnly: true);

        $pdf = $this->renderCaseReport->execute($injury);

        $this->auditLogService->log(AuditAction::PatientCaseReportViewed, $injury);

        return [
            'pdf' => $pdf,
            'filename' => 'case-report-'.$injuryId.'-'.now()->format('Y-m-d').'.pdf',
        ];
    }

    public function getSessionReportForViewing(int $sessionId, int $userId): array
    {
        [$session] = $this->access->session($userId, $sessionId);

        $pdf = $this->renderSessionReport->execute($session);

        $this->auditLogService->log(AuditAction::PatientSessionReportViewed, $session);

        return [
            'pdf' => $pdf,
            'filename' => 'session-report-'.$sessionId.'-'.now()->format('Y-m-d').'.pdf',
        ];
    }
}
