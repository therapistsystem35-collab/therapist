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

        // The dashboard "Active patients" and patients-list
        // "Inactive Patients" counts for the unlinking therapist are
        // now potentially stale (the patients row itself is left in
        // place — see class docblock — but the displayed counts can
        // still drift if downstream callers ever start gating on the
        // pivot row). Both keys are busted together so the stat cards
        // can never disagree after a mutation.
        Cache::forget(PatientRepository::activePatientCountKey($therapistProfileId));
        Cache::forget(PatientRepository::inactivePatientCountKey($therapistProfileId));
    }
}
