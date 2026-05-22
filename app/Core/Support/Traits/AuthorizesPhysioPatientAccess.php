<?php

declare(strict_types=1);

namespace App\Core\Support\Traits;

use App\Domains\Patients\Models\Patient;
use Illuminate\Support\Facades\DB;

trait AuthorizesPhysioPatientAccess
{
    protected function therapistUserId(): int
    {
        return (int) auth()->id();
    }

    protected function authorizePatientOwnership(int $patientId): void
    {
        $therapistProfileId = (int) (auth()->user()?->therapistProfile?->id ?? 0);

        $owns = $therapistProfileId !== 0
            && Patient::query()
                ->where('id', $patientId)
                ->where('therapist_id', $therapistProfileId)
                ->exists();

        abort_unless($owns, 403);
    }

    protected function authorizeCaseBelongsToPatient(int $caseId, int $patientUserId): void
    {
        abort_unless(
            DB::table('injuries')
                ->where('id', $caseId)
                ->where('user_id', $patientUserId)
                ->exists(),
            403
        );
    }

    protected function authorizeSessionBelongsToCase(int $sessionId, int $caseId): void
    {
        abort_unless(
            DB::table('workout_sessions')
                ->where('id', $sessionId)
                ->where('injury_id', $caseId)
                ->exists(),
            403
        );
    }
}
