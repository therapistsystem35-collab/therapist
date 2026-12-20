<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Services;

use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Support\CaseMutationGuard;
use App\Domains\PatientPortal\Repositories\PatientPortalRepository;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Domains\Sessions\Models\WorkoutSession;
use Symfony\Component\HttpFoundation\Response;

/**
 * The one ownership check of the patient portal, shared by the case pages, the queued PDF exports and
 * the inline PDF views. A record is the viewer's when its patient row (one therapist relationship)
 * belongs to them, as the patient or an active guardian, and reports access is approved.
 * Unknown ids are 404, someone else's (or access not approved) 403.
 */
final class PatientRecordAccessGuard
{
    public function __construct(
        private readonly PatientPortalRepository $repository,
    ) {}

    public function patient(int $viewerId, int $patientId): Patient
    {
        $patient = $this->repository->findPatientById($patientId);
        abort_unless($patient instanceof Patient, Response::HTTP_NOT_FOUND);
        $this->authorize($viewerId, $patient);

        return $patient;
    }

    /**
     * A case of the viewer with the patient row of its therapist relationship. `$closedOnly` (case
     * reports): an open case is 403.
     *
     * @return array{0: Injury, 1: Patient}
     */
    public function case(int $viewerId, int $injuryId, bool $closedOnly = false): array
    {
        $injury = $this->repository->findInjuryById($injuryId);
        abort_unless($injury instanceof Injury, Response::HTTP_NOT_FOUND);
        $patient = $this->caseRelationship($viewerId, $injury);
        abort_if($closedOnly && ! CaseMutationGuard::isClosed($injury), Response::HTTP_FORBIDDEN);

        return [$injury, $patient];
    }

    /**
     * A session of the viewer with its case.
     *
     * @return array{0: WorkoutSession, 1: Injury}
     */
    public function session(int $viewerId, int $sessionId): array
    {
        $session = $this->repository->findSessionWithInjury($sessionId);
        abort_unless($session instanceof WorkoutSession, Response::HTTP_NOT_FOUND);
        $injury = $session->injury;
        abort_unless($injury instanceof Injury, Response::HTTP_NOT_FOUND);
        $this->caseRelationship($viewerId, $injury);

        return [$session, $injury];
    }

    private function caseRelationship(int $viewerId, Injury $injury): Patient
    {
        $patient = $this->repository->findPatientForInjuryRelationship((int) $injury->user_id, (int) $injury->therapist_id);
        abort_unless($patient instanceof Patient, Response::HTTP_NOT_FOUND);
        $this->authorize($viewerId, $patient);

        return $patient;
    }

    private function authorize(int $viewerId, Patient $patient): void
    {
        abort_unless($this->repository->userOwnsPatient($viewerId, (int) $patient->id), Response::HTTP_FORBIDDEN);
        abort_unless(
            $patient->reports_access_status === PatientReportsAccessStatus::Approved,
            Response::HTTP_FORBIDDEN,
        );
    }
}
