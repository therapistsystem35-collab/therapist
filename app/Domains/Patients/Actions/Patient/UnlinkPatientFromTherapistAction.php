<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Patient;

use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PatientRepository;
use App\Domains\Therapists\Models\TherapistProfile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Removes the therapist–patient link row from `patient_therapist_visits`.
 *
 * Ownership scoping now lives on `patients.therapist_id` (see Rule 2/3/4),
 * so unlinking only needs to clear the legacy pivot row. The `patients`
 * row itself is intentionally left untouched: its `therapist_id` remains
 * as a record of who created the card. Unlinking just removes the pivot
 * (portal-access) row.
 */
class UnlinkPatientFromTherapistAction
{
    /**
     * @param  int  $patientId        Primary key on `patients.id`
     * @param  int  $therapistUserId  Authenticated therapist's `users.id` (not therapist_profiles.id)
     */
    public function execute(int $patientId, int $therapistUserId): void
    {
        $patient = Patient::query()->findOrFail($patientId);

        $therapistProfileId = (int) TherapistProfile::query()
            ->where('user_id', $therapistUserId)
            ->value('id');

        if ($therapistProfileId === 0) {
            return;
        }

        DB::table('patient_therapist_visits')
            ->where('patient_id', $patient->id)
            ->where('therapist_id', $therapistProfileId)
            ->delete();

        // The dashboard "Active patients" count for the unlinking
        // therapist is now potentially stale (the patients row itself
        // is left in place — see class docblock — but the displayed
        // count can still drift if downstream callers ever start
        // gating on the pivot row).
        Cache::forget(PatientRepository::activePatientCountKey($therapistProfileId));
    }
}
