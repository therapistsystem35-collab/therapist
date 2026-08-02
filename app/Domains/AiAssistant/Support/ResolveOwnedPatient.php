<?php

declare(strict_types=1);

namespace App\Domains\AiAssistant\Support;

use App\Domains\Patients\Interface\Services\IPatientService;
use App\Domains\Patients\Models\Patient;

final class ResolveOwnedPatient
{
    public function __construct(
        private readonly IPatientService $patientService,
    ) {}

    public function find(int $therapistId, ?int $patientId, ?string $fileNo): ?Patient
    {
        $hasPatientId = $patientId !== null && $patientId > 0;
        $normalizedFileNo = is_string($fileNo) ? trim($fileNo) : '';
        $hasFileNo = $normalizedFileNo !== '';

        if (! $hasPatientId && ! $hasFileNo) {
            return null;
        }

        if ($hasPatientId) {
            return $this->patientService->findForTherapist($patientId, $therapistId);
        }

        return Patient::query()
            ->where('therapist_id', $therapistId)
            ->where('file_no', $normalizedFileNo)
            ->with('user')
            ->first();
    }
}
