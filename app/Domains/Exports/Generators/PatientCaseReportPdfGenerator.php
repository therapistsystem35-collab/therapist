<?php

declare(strict_types=1);

namespace App\Domains\Exports\Generators;

use App\Domains\Exports\DTO\GeneratedExportBinary;
use App\Domains\Exports\Enums\ExportKind;
use App\Domains\Exports\Interface\Generators\ExportGeneratorInterface;
use App\Domains\Exports\Models\GeneratedExport;
use App\Domains\Injuries\Models\Injury;
use App\Domains\PatientPortal\Actions\RenderPatientCaseReportAction;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;

final class PatientCaseReportPdfGenerator implements ExportGeneratorInterface
{
    public function __construct(
        private readonly RenderPatientCaseReportAction $action,
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function kind(): ExportKind
    {
        return ExportKind::PatientCaseReportPdf;
    }

    public function generate(GeneratedExport $export): GeneratedExportBinary
    {
        $payload = $export->payload ?? [];
        $injury = Injury::query()->findOrFail((int) ($payload['injuryId'] ?? 0));

        $pdf = $this->action->execute($injury);
        $this->auditLogService->log('patient.case_report_downloaded', $injury, (int) $export->user_id);

        return new GeneratedExportBinary(
            contents: $pdf->output(),
            fileName: 'case-report-'.$injury->id.'-'.now()->format('Y-m-d').'.pdf',
            mimeType: 'application/pdf',
        );
    }
}
