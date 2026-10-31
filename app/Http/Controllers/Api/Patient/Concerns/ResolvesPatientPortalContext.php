<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Patient\Concerns;

use App\Domains\Injuries\Models\Injury;
use App\Domains\PatientPortal\Repositories\PatientPortalRepository;
use App\Domains\PatientPortal\Services\PatientPortalService;
use App\Domains\Patients\Enums\PatientReportsAccessStatus;
use App\Domains\Patients\Models\Patient;
use App\Http\Support\Spa\SpaEncryptedId;

trait ResolvesPatientPortalContext
{
    protected function resolveOwnedPatientRelationship(
        string $patientEnc,
        int $viewerUserId,
        PatientPortalService $portal,
        PatientPortalRepository $repository,
        bool $requireApproved = false,
    ): Patient {
        $patientId = SpaEncryptedId::decodeOrAbort($patientEnc);
        $patient = $portal->findPatientById($patientId);
        abort_if($patient === null, 404);
        abort_unless($repository->userOwnsPatient($viewerUserId, $patientId), 403);

        if ($requireApproved) {
            abort_unless(
                $patient->reports_access_status === PatientReportsAccessStatus::Approved,
                403,
            );
        }

        return $patient;
    }

    protected function resolveApprovedCase(
        string $caseEnc,
        int $viewerUserId,
        PatientPortalService $portal,
        PatientPortalRepository $repository,
    ): array {
        $injuryId = SpaEncryptedId::decodeOrAbort($caseEnc);
        $injury = $portal->findInjuryById($injuryId);
        abort_unless($injury instanceof Injury, 404);

        $patient = $portal->findPatientForInjuryRelationship(
            (int) $injury->user_id,
            (int) $injury->therapist_id,
        );
        abort_unless($patient instanceof Patient, 404);
        abort_unless($repository->userOwnsPatient($viewerUserId, (int) $patient->id), 403);
        abort_unless(
            $patient->reports_access_status === PatientReportsAccessStatus::Approved,
            403,
        );

        return [$patient, $injury];
    }
}
