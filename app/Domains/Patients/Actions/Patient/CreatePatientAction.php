<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Patient;

use App\Domains\Patients\DTO\Patient\CreatePatientData;
use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;

class CreatePatientAction
{
    public function __construct(
        private readonly IPatientService $patientService,
    ) {}

    public function execute(
        CreatePatientData $data,
        ?int $therapistId = null,
        ?int $existingUserId = null,
    ): Patient {
        return $this->patientService->createForTherapist($data, $therapistId, $existingUserId);
    }
}
