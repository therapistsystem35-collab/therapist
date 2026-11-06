<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Patient\Support;

use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\PatientPortal\Repositories\PatientPortalRepository;
use App\Domains\PatientPortal\Services\PatientPortalService;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Users\Models\User;

/**
 * Resolves the route ids of the patient API to records the signed-in patient (or an active guardian of
 * the patient) owns, with reports access approved. Unknown ids are 404, someone else's 403. One guard for
 * the case pages and the PDF exports.
 */
final class PatientRecords
{
    public function __construct(
        private readonly PatientPortalService $portal,
        private readonly PatientPortalRepository $patients,
    ) {}

    /** The signed-in patient; 403 for anyone else. */
    public static function viewer(): User
    {
        $user = request()->user();
        abort_unless($user instanceof User && $user->isPatient(), 403);

        return $user;
    }

    /** A patient row (one therapist relationship) of the viewer. */
    public function relationship(User $viewer, string $patient): Patient
    {
        $patientId = EncryptedId::decode($patient);
        $record = $this->portal->findPatientById($patientId);
        abort_unless($record instanceof Patient, 404);
        $this->authorize($viewer, $record);

        return $record;
    }

    /**
     * A case of the viewer, with the patient row of its therapist relationship.
     *
     * @return array{0: Injury, 1: Patient}
     */
    public function case(User $viewer, string $injury): array
    {
        $record = $this->portal->findInjuryById(EncryptedId::decode($injury));
        abort_unless($record instanceof Injury, 404);

        return [$record, $this->caseRelationship($viewer, $record)];
    }

    /**
     * A session of the viewer, with its case.
     *
     * @return array{0: WorkoutSession, 1: Injury}
     */
    public function session(User $viewer, string $session): array
    {
        $record = $this->portal->findSessionWithInjury(EncryptedId::decode($session));
        abort_unless($record instanceof WorkoutSession, 404);
        $injury = $record->injury;
        abort_unless($injury instanceof Injury, 404);
        $this->caseRelationship($viewer, $injury);

        return [$record, $injury];
    }

    private function caseRelationship(User $viewer, Injury $injury): Patient
    {
        $patient = $this->portal->findPatientForInjuryRelationship((int) $injury->user_id, (int) $injury->therapist_id);
        abort_unless($patient instanceof Patient, 404);
        $this->authorize($viewer, $patient);

        return $patient;
    }

    private function authorize(User $viewer, Patient $patient): void
    {
        abort_unless($this->patients->userOwnsPatient((int) $viewer->id, (int) $patient->id), 403);
        abort_unless($patient->reports_access_status === PatientReportsAccessStatus::Approved, 403);
    }
}
