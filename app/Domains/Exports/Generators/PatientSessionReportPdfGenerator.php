<?php

declare(strict_types=1);

namespace App\Domains\Exports\Generators;

use App\Domains\Exports\DTO\GeneratedExportBinary;
use App\Domains\Exports\Enums\ExportKind;
use App\Domains\Exports\Interface\Generators\ExportGeneratorInterface;
use App\Domains\Exports\Models\GeneratedExport;
use App\Domains\PatientPortal\Actions\RenderPatientSessionReportAction;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;

final class PatientSessionReportPdfGenerator implements ExportGeneratorInterface
{
    public function __construct(
        private readonly RenderPatientSessionReportAction $action,
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function kind(): ExportKind
    {
        return ExportKind::PatientSessionReportPdf;
    }

    public function generate(GeneratedExport $export): GeneratedExportBinary
    {
        $payload = $export->payload ?? [];
        $session = WorkoutSession::query()->with('injury')->findOrFail((int) ($payload['sessionId'] ?? 0));

        $pdf = $this->action->execute($session);
        $this->auditLogService->log('patient.session_report_downloaded', $session, (int) $export->user_id);

        return new GeneratedExportBinary(
            contents: $pdf->output(),
            fileName: 'session-report-'.$session->id.'-'.now()->format('Y-m-d').'.pdf',
            mimeType: 'application/pdf',
        );
    }
}
