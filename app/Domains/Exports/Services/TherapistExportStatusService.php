<?php

declare(strict_types=1);

namespace App\Domains\Exports\Services;

use App\Domains\Exports\DTO\TherapistExportStatusData;
use App\Domains\Exports\Enums\TherapistExportStatus;
use App\Domains\Exports\Models\TherapistExportRequest;

final class TherapistExportStatusService
{
    public function execute(int $therapistUserId): TherapistExportStatusData
    {
        if ($therapistUserId <= 0) {
            return TherapistExportStatusData::empty();
        }

        $latest = TherapistExportRequest::query()
            ->where('therapist_id', $therapistUserId)
            ->latest('id')
            ->first();

        return new TherapistExportStatusData(
            status: $latest?->status->value,
            progressPercent: $latest?->progress_percent,
            currentStep: $latest?->current_step,
            patientsProcessed: $latest?->patients_processed,
            totalPatients: $latest?->total_patients,
            etaSeconds: $this->estimateSecondsRemaining($latest),
        );
    }

    private function estimateSecondsRemaining(?TherapistExportRequest $request): ?int
    {
        if ($request === null
            || $request->status !== TherapistExportStatus::Generating
            || $request->export_started_at === null
            || $request->patients_processed === null
            || $request->patients_processed <= 0
            || $request->total_patients === null
            || $request->total_patients <= $request->patients_processed
        ) {
            return null;
        }

        $elapsedSeconds = $request->export_started_at->diffInSeconds(now());
        $perPatientSeconds = $elapsedSeconds / $request->patients_processed;
        $remainingPatients = $request->total_patients - $request->patients_processed;

        return (int) round($perPatientSeconds * $remainingPatients);
    }
}
