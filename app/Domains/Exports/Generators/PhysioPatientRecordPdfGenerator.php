<?php

declare(strict_types=1);

namespace App\Domains\Exports\Generators;

use App\Domains\Exports\DTO\GeneratedExportBinary;
use App\Domains\Exports\Enums\ExportKind;
use App\Domains\Exports\Interface\Generators\ExportGeneratorInterface;
use App\Domains\Exports\Models\GeneratedExport;
use App\Domains\Patients\Actions\ExportPatientRecordAction;
use App\Domains\Patients\Models\Patient;

final class PhysioPatientRecordPdfGenerator implements ExportGeneratorInterface
{
    public function __construct(
        private readonly ExportPatientRecordAction $action,
    ) {}

    public function kind(): ExportKind
    {
        return ExportKind::PhysioPatientRecordPdf;
    }

    public function generate(GeneratedExport $export): GeneratedExportBinary
    {
        $payload = $export->payload ?? [];
        $patient = Patient::query()->findOrFail((int) ($payload['patientId'] ?? 0));
        $sections = $payload['sections'] ?? [];

        $pdf = $this->action->execute($patient, is_array($sections) ? $sections : []);

        return new GeneratedExportBinary(
            contents: $pdf->output(),
            fileName: 'patient-record-'.$patient->file_no.'-'.now()->format('Y-m-d').'.pdf',
            mimeType: 'application/pdf',
        );
    }
}
