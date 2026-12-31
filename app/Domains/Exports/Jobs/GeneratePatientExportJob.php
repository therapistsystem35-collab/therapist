<?php

declare(strict_types=1);

namespace App\Domains\Exports\Jobs;

use App\Core\Audit\Enums\AuditAction;
use App\Domains\Exports\Actions\GeneratePatientExportAction;
use App\Domains\Exports\Models\PatientExportRequest;
use App\Support\Localization\PublicLocale;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\App;
use Throwable;

/**
 * @extends AbstractExportGenerationJob<PatientExportRequest>
 */
final class GeneratePatientExportJob extends AbstractExportGenerationJob
{
    public int $timeout = 600;

    /** Locale of the request, so the queue worker prints the PDF in the patient's language. */
    public string $locale = 'en';

    public function __construct(
        public readonly int $patientExportRequestId,
        string $locale = 'en',
    ) {
        $this->locale = PublicLocale::normalize($locale);
        $this->connection = 'exports';
        $this->queue = 'exports';
    }

    protected function findRequest(): ?Model
    {
        return PatientExportRequest::query()->find($this->patientExportRequestId);
    }

    /** @param  PatientExportRequest  $request */
    protected function generate(Model $request): void
    {
        $previousLocale = App::getLocale();
        App::setLocale($this->locale);

        try {
            app(GeneratePatientExportAction::class)->execute($request);
        } finally {
            App::setLocale($previousLocale);
        }

        $request->refresh();
    }

    protected function ownerName(Model $request): string
    {
        return 'Patient';
    }

    protected function downloadRouteName(): string
    {
        return 'patient.exports.download';
    }

    /** @param  PatientExportRequest  $request */
    protected function exportLabel(Model $request): string
    {
        return $request->export_type->label();
    }

    protected function failedAuditAction(): AuditAction
    {
        return AuditAction::PatientExportFailed;
    }

    /** @param  PatientExportRequest  $request */
    protected function failedAuditMetadata(Model $request, Throwable $exception): array
    {
        return [
            'patient_user_id' => $request->patient_user_id,
            'export_type' => $request->export_type->value,
            'exception_class' => $exception::class,
        ];
    }

    protected function logLabel(): string
    {
        return 'Patient export';
    }

    protected function logContext(): array
    {
        return ['patient_export_request_id' => $this->patientExportRequestId];
    }

    protected function logsStepFailures(): bool
    {
        return false;
    }
}
