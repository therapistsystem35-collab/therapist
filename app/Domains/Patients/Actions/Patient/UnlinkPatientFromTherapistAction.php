<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Patient;

use App\Domains\Patients\Models\Patient;
use Illuminate\Support\Facades\DB;

class UnlinkPatientFromTherapistAction
{
    public function execute(int $patientId, int $therapistUserId): void
    {
        $patient = Patient::query()->findOrFail($patientId);

        DB::table('patient_therapist_visits')
            ->where('patient_user_id', $patient->user_id)
            ->where('therapist_user_id', $therapistUserId)
            ->delete();
    }
}
