<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Actions;

use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Core\Audit\Services\AuditLogService;

final class AutoDeclineStalePendingReportsAccessAction
{
    public const int STALE_AFTER_DAYS = 7;

    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    public function execute(): int
    {
        $stale = Patient::query()
            ->where('reports_access_status', PatientReportsAccessStatus::Pending->value)
            ->whereNotNull('pending_since')
            ->where('pending_since', '<', now()->subDays(self::STALE_AFTER_DAYS))
            ->get();

        $declined = 0;

        foreach ($stale as $patient) {
            $patient->forceFill([
                'reports_access_status' => PatientReportsAccessStatus::Declined->value,
            ])->save();

            $this->auditLogService->log(
                'patient.reports_access_auto_declined',
                $patient,
                null,
                ['reports_access_status' => PatientReportsAccessStatus::Pending->value],
                ['reports_access_status' => PatientReportsAccessStatus::Declined->value],
            );

            $declined++;
        }

        return $declined;
    }
}
