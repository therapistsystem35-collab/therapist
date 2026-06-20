<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Patient;

use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Repositories\PatientRepository;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Therapists\Models\TherapistProfile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Removes a patient from this therapist's list.
 *
 * Ownership lives on `patients.therapist_id`. "Removing" the patient
 * soft-deletes the `patients` row so it is excluded from the therapist's
 * list query (which calls `Patient::query()` and inherits the global
 * SoftDeletes scope). The legacy `patient_therapist_visits` pivot row
 * is also deleted for consistency.
 *
 * Soft delete — not hard delete — preserves clinical data and audit
 * history; an admin can restore the record if needed.
 */
class UnlinkPatientFromTherapistAction
{
    public function __construct(
        private readonly IAuditLogService $auditLogService,
    ) {}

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

        // Soft-delete the patients row so the therapist's list query
        // (filtered on patients.therapist_id) stops returning this record.
        $patient->delete();

        // Also clean up the legacy pivot row.
        DB::table('patient_therapist_visits')
            ->where('patient_id', $patient->id)
            ->where('therapist_id', $therapistProfileId)
            ->delete();

        $this->auditLogService->log(
            'patient.unlinked',
            $patient,
            null,
            [],
            ['therapist_profile_id' => $therapistProfileId],
        );

        Cache::forget(PatientRepository::activePatientCountKey($therapistProfileId));
        Cache::forget(PatientRepository::inactivePatientCountKey($therapistProfileId));
    }
}
