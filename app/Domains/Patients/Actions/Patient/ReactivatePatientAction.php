<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Patient;

use App\Domains\Patients\Interface\Services\IPatientService;

/**
 * Clear a manual deactivation. The patient's effective status (the
 * UI badge) is still derived from open cases — reactivating only
 * removes the override flag.
 */
final class ReactivatePatientAction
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
        $this->patientService->reactivatePatient($patientId, $therapistProfileId);
    }
}
