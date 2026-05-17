<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Patient;

use App\Domains\Patients\Models\Patient;
use Illuminate\Support\Facades\DB;

/**
 * Removes the therapist–patient link for one physio user.
 *
 * 1. Deletes the matching row in `patient_therapist_visits` (patient_user_id + therapist_user_id).
 * 2. If no other therapist is still linked to that patient user:
 *    - Soft-deletes the `patients` row (sets `deleted_at`).
 *    - Sets `users.account_activated` to false (blocks Phase 2 OTP login).
 *
 * If another therapist still has a visit row, only the pivot is removed; the patient stays active.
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
        $patientUserId = (int) $patient->user_id;

        DB::transaction(function () use ($patient, $patientUserId, $therapistUserId): void {
            DB::table('patient_therapist_visits')
                ->where('patient_user_id', $patientUserId)
                ->where('therapist_user_id', $therapistUserId)
                ->delete();

            $hasOtherTherapists = DB::table('patient_therapist_visits')
                ->where('patient_user_id', $patientUserId)
                ->exists();

            if (! $hasOtherTherapists) {
                Patient::withoutEvents(fn () => Patient::query()
                    ->where('id', $patient->id)
                    ->delete());

                DB::table('users')
                    ->where('id', $patientUserId)
                    ->update(['account_activated' => false]);
            }
        });
    }
}
