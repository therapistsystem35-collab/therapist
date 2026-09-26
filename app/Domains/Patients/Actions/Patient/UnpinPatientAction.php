<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Patient;

use App\Domains\Patients\DTO\Patient\UnpinPatientData;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Support\PatientPinOrder;
use Illuminate\Auth\Access\AuthorizationException;

class UnpinPatientAction
{
    public function execute(UnpinPatientData $data): Patient
    {
        $patient = Patient::query()->findOrFail($data->patientId);

        if ((int) $patient->therapist_id !== $data->therapistUserId) {
            throw new AuthorizationException('This patient is not linked to your practice.');
        }

        if (! (bool) $patient->is_pinned) {
            return $patient;
        }

        PatientPinOrder::clearAndRecompact($patient);

        return $patient->refresh();
    }
}
