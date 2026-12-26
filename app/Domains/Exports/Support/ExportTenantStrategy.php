<?php

declare(strict_types=1);

namespace App\Domains\Exports\Support;

use App\Core\Audit\Enums\AuditAction;
use App\Domains\Exports\Exceptions\AdminExportNotAvailableException;
use App\Domains\Exports\Exceptions\PatientExportNotAvailableException;
use App\Domains\Exports\Exceptions\PhysioExportNotAvailableException;
use App\Domains\Exports\Exceptions\TherapistExportNotAvailableException;
use App\Domains\Exports\Models\AdminExportRequest;
use App\Domains\Exports\Models\PatientExportRequest;
use App\Domains\Exports\Models\PhysioExportRequest;
use App\Domains\Exports\Models\TherapistExportRequest;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;
use Throwable;

/**
 * Panel/tenant differences for the shared export lifecycle engines.
 * Concrete profile — not an interface (TheraLink: no 1:1 I* for this).
 */
final readonly class ExportTenantStrategy
{
    /**
     * @param  class-string<Model>  $modelClass
     * @param  class-string<Throwable>  $notAvailableExceptionClass
     */
    private function __construct(
        public string $modelClass,
        public string $auditPrefix,
        public string $generatingStuckColumn,
        public bool $requireRequesterMatch,
        private string $notAvailableExceptionClass,
    ) {}

    public static function physio(): self
    {
        return new self(
            modelClass: PhysioExportRequest::class,
            auditPrefix: 'physio',
            generatingStuckColumn: 'updated_at',
            requireRequesterMatch: true,
            notAvailableExceptionClass: PhysioExportNotAvailableException::class,
        );
    }

    public static function admin(): self
    {
        return new self(
            modelClass: AdminExportRequest::class,
            auditPrefix: 'admin',
            generatingStuckColumn: 'updated_at',
            requireRequesterMatch: true,
            notAvailableExceptionClass: AdminExportNotAvailableException::class,
        );
    }

    public static function therapist(): self
    {
        return new self(
            modelClass: TherapistExportRequest::class,
            auditPrefix: 'therapist',
            generatingStuckColumn: 'export_started_at',
            requireRequesterMatch: false,
            notAvailableExceptionClass: TherapistExportNotAvailableException::class,
        );
    }

    public static function patient(): self
    {
        return new self(
            modelClass: PatientExportRequest::class,
            auditPrefix: 'patient',
            generatingStuckColumn: 'updated_at',
            requireRequesterMatch: true,
            notAvailableExceptionClass: PatientExportNotAvailableException::class,
        );
    }

    /** `{prefix}.export_{suffix}`, e.g. physio.export_expired. ExportTenantStrategyAuditActionTest pins every pair in use. */
    public function auditAction(string $suffix): AuditAction
    {
        return AuditAction::from("{$this->auditPrefix}.export_{$suffix}");
    }

    /**
     * @return array<string, mixed>
     */
    public function auditContext(Model $request): array
    {
        $context = [];

        if ($request->getAttribute('therapist_id') !== null) {
            $context['therapist_id'] = (int) $request->getAttribute('therapist_id');
        }

        if ($request->getAttribute('admin_id') !== null) {
            $context['admin_id'] = (int) $request->getAttribute('admin_id');
        }

        if ($request->getAttribute('patient_user_id') !== null) {
            $context['patient_user_id'] = (int) $request->getAttribute('patient_user_id');
        }

        $exportType = $request->getAttribute('export_type');

        if ($exportType instanceof \BackedEnum) {
            $context['export_type'] = $exportType->value;
        }

        return $context;
    }

    public function notAvailable(string $message): Throwable
    {
        $class = $this->notAvailableExceptionClass;

        return new $class($message);
    }

    public function downloadFileName(Model $request): string
    {
        if ($request instanceof PhysioExportRequest) {
            return $request->file_name ?? 'export.'.$request->export_type->extension();
        }

        if ($request instanceof PatientExportRequest) {
            return $request->file_name ?? 'export.'.$request->export_type->extension();
        }

        if ($request instanceof AdminExportRequest) {
            return $request->file_name ?? 'export.'.$request->export_type->extension();
        }

        if ($request instanceof TherapistExportRequest) {
            $therapistName = ($request->therapist?->fullName() ?? '') ?: 'Therapist';
            $safeName = preg_replace('/[^\pL\pN]+/u', '_', $therapistName) ?? 'Therapist';
            $date = $request->generated_at?->format('Ymd') ?? now()->format('Ymd');

            return trim($safeName, '_')."_Export_{$date}.zip";
        }

        throw new RuntimeException('Unsupported export request model for download filename.');
    }
}
