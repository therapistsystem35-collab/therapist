<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Patient;

use App\Domains\Patients\Interface\Services\IPatientService;

/**
 * Admin-only. Not called from therapist panel.
 *
 * Force-deactivate a patient. The patient row is left fully intact —
 * `is_active = false` is a soft flag only; no rows are deleted.
 */
final class DeactivatePatientAction
{
    public function __construct(
        private readonly IPatientService $patientService,
    ) {}

    /**
     * @param  int  $patientId           Primary key on `patients.id`
     * @param  int  $therapistProfileId  `therapist_profiles.id` of the owning therapist
     */
    public function execute(int $patientId, int $therapistProfileId): void
    {
        $this->patientService->deactivatePatient($patientId, $therapistProfileId);
    }
}
