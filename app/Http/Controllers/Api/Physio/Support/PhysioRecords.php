<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio\Support;

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Injuries\Services\PhysioCaseSessionGuard;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\PatientService;

/**
 * Resolves the `{patient}` and `{case}` route ids of the physio API within the acting therapist's
 * own records, then runs the policy for `$ability`. Not a global route binding: admin and patient
 * routes reuse the `{patient}` name with other scoping.
 */
final class PhysioRecords
{
    public function __construct(
        private readonly PatientService $patients,
        private readonly InjuryService $injuries,
        private readonly PhysioCaseSessionGuard $guard,
    ) {}

    public function patient(string $patient, string $ability = 'view'): Patient
    {
        $patientId = EncryptedId::decode($patient);
        $therapistId = (int) auth()->id();
        $this->guard->authorizePatientOwnership($patientId, $therapistId);

        $record = $this->patients->findForTherapist($patientId, $therapistId);
        abort_if($record === null, 404);
        $record->loadMissing('user');
        abort_unless(auth()->user()?->can($ability, $record) ?? false, 403);

        return $record;
    }

    public function case(string $patient, string $case, string $ability = 'view'): Injury
    {
        $owner = $this->patient($patient, $ability);
        $caseId = EncryptedId::decode($case);
        $therapistId = (int) auth()->id();
        $this->guard->authorizeCaseOwnership($caseId, (int) $owner->user_id, $therapistId);

        $injury = $this->injuries->findForPatient($caseId, (int) $owner->user_id);
        abort_if($injury === null, 404);
        abort_unless((int) $injury->therapist_id === $therapistId, 403);
        abort_unless(auth()->user()?->can($ability, $injury) ?? false, 403);
        $injury->setRelation('patient', $owner);

        return $injury;
    }
}
