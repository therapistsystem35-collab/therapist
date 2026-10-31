<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Physio\Concerns;

use App\Domains\Injuries\Exceptions\InvalidCaseStateException;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Services\InjuryService;
use App\Domains\Injuries\Services\PhysioCaseSessionGuard;
use App\Domains\Patients\Models\Patient;
use App\Domains\Patients\Services\PatientService;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Sessions\Services\SessionService;
use App\Http\Support\Spa\SpaEncryptedId;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

trait ResolvesPhysioCaseContext
{
    protected function assertCaseOpenForSpa(PhysioCaseSessionGuard $guard, Injury $case): void
    {
        try {
            $guard->assertCaseOpen($case);
        } catch (InvalidCaseStateException $exception) {
            throw ValidationException::withMessages([
                'case' => [$exception->getMessage()],
            ]);
        }
    }

    protected function resolveOwnedPatient(string $patientEnc, int $therapistId, PatientService $patients): Patient
    {
        $patientId = SpaEncryptedId::decodeOrAbort($patientEnc);
        $patient = $patients->findForTherapist($patientId, $therapistId);
        abort_if($patient === null, 404);
        Gate::authorize('view', $patient);

        return $patient;
    }

    protected function resolveOwnedCase(
        Patient $patient,
        string $caseEnc,
        int $therapistId,
        InjuryService $injuries,
    ): Injury {
        $caseId = SpaEncryptedId::decodeOrAbort($caseEnc);
        $case = $injuries->findOwnedCaseRowForTherapist(
            $caseId,
            (int) $patient->user_id,
            $therapistId,
        );
        abort_if($case === null, 404);
        Gate::authorize('view', $case);

        return $case;
    }

    protected function resolveOwnedSession(
        Injury $case,
        string $sessionEnc,
        SessionService $sessions,
        PhysioCaseSessionGuard $guard,
    ): WorkoutSession {
        $sessionId = SpaEncryptedId::decodeOrAbort($sessionEnc);
        $guard->authorizeSessionBelongsToCase($sessionId, (int) $case->id);
        $session = $sessions->findById($sessionId);
        abort_if($session === null, 404);
        Gate::authorize('view', $session);

        return $session;
    }
}
