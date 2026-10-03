<?php

declare(strict_types=1);

namespace App\Filament\Physio\Patients\Concerns;

use App\Domains\Injuries\DTO\ResolvedPhysioSessionOwnership;
use App\Domains\Injuries\Services\PhysioSessionOwnershipContext;

/**
 * Shared mount path for CaseSessionPanel and nested session islands.
 * Relies on PhysioSessionOwnershipContext (RequestMemo) so sibling mounts
 * in the same request do not repeat the ownership DB waterfall.
 *
 * Host components must declare #[Locked] int $patientId / $caseId / $sessionId
 * and use AuthorizesPhysioPatientAccess (for therapistUserId()).
 */
trait MountsAuthorizedSessionContext
{
    protected function mountAuthorizedSessionContext(int $patientId, int $caseId, int $sessionId): ResolvedPhysioSessionOwnership
    {
        abort_unless(auth()->user()?->isPhysioTherapist(), 403);

        $resolved = app(PhysioSessionOwnershipContext::class)->resolve(
            $patientId,
            $caseId,
            $sessionId,
            $this->therapistUserId(),
        );

        $this->patientId = $resolved->patientId();
        $this->caseId = $resolved->caseId();
        $this->sessionId = $resolved->sessionId();

        return $resolved;
    }
}
