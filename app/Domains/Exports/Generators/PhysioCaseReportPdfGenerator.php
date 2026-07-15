<?php

declare(strict_types=1);

namespace App\Domains\Exports\Generators;

use App\Domains\Exports\DTO\GeneratedExportBinary;
use App\Domains\Exports\Enums\ExportKind;
use App\Domains\Exports\Interface\Generators\ExportGeneratorInterface;
use App\Domains\Exports\Models\GeneratedExport;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Actions\ExportCaseReportAction;
use App\Domains\Patients\Models\Patient;

final class PhysioCaseReportPdfGenerator implements ExportGeneratorInterface
{
    public function __construct(
        private readonly ExportCaseReportAction $action,
    ) {}

    public function kind(): ExportKind
    {
        return ExportKind::PhysioCaseReportPdf;
    }

    public function generate(GeneratedExport $export): GeneratedExportBinary
    {
        $payload = $export->payload ?? [];
        $patient = Patient::query()->findOrFail((int) ($payload['patientId'] ?? 0));
        $case = Injury::query()->findOrFail((int) ($payload['caseId'] ?? 0));
        $sections = $payload['sections'] ?? [];

        $pdf = $this->action->execute($patient, $case, is_array($sections) ? $sections : []);

        return new GeneratedExportBinary(
            contents: $pdf->output(),
            fileName: 'case-report-'.$case->id.'-'.now()->format('Y-m-d').'.pdf',
            mimeType: 'application/pdf',
        );
    }
}
