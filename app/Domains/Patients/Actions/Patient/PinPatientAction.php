<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Patient;

use App\Domains\Patients\DTO\Patient\PinPatientData;
use App\Domains\Patients\Exceptions\PatientPinLimitExceededException;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Support\PatientPinOrder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class PinPatientAction
{
    public function execute(PinPatientData $data): Patient
    {
        return DB::transaction(function () use ($data): Patient {
            $patient = Patient::query()->lockForUpdate()->findOrFail($data->patientId);

            if ((int) $patient->therapist_id !== $data->therapistUserId) {
                throw new AuthorizationException('This patient is not linked to your practice.');
            }

            if ((bool) $patient->is_pinned) {
                return $patient;
            }

            Patient::query()
                ->where('therapist_id', $data->therapistUserId)
                ->where('is_pinned', true)
                ->lockForUpdate()
                ->get(['id']);

            $count = PatientPinOrder::countForTherapist($data->therapistUserId);
            if ($count >= PatientPinOrder::MAX_PINNED) {
                throw PatientPinLimitExceededException::maxReached(PatientPinOrder::MAX_PINNED);
            }

            $patient->forceFill([
                'is_pinned' => true,
                'pinned_position' => PatientPinOrder::nextPosition($data->therapistUserId),
            ])->save();

            return $patient->refresh();
        });
    }
}
