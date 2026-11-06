<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Therapists;

use App\Domains\Exports\DTO\TherapistExportStatusData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Progress of a therapist's full data export.
 *
 * @mixin TherapistExportStatusData
 */
final class TherapistExportStatusResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var TherapistExportStatusData $status */
        $status = $this->resource;

        return [
            'status' => $status->status,
            'progress_percent' => $status->progressPercent,
            'current_step' => $status->currentStep,
            'patients_processed' => $status->patientsProcessed,
            'total_patients' => $status->totalPatients,
            'eta_seconds' => $status->etaSeconds,
        ];
    }
}
