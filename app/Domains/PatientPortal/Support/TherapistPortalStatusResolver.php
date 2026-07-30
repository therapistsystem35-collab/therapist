<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Support;

use App\Domains\PatientPortal\Enums\PortalAccessBadge;
use App\Domains\PatientPortal\Enums\TherapistPortalStatus;
use App\Domains\PatientPortal\Services\PatientPortalActivationService;
use App\Domains\Users\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class TherapistPortalStatusResolver
{
    public function __construct(
        private readonly PatientPortalActivationService $activationService,
    ) {}

    public function resolveForPatientUser(?User $patientUser): TherapistPortalStatus
    {
        if ($patientUser === null) {
            return TherapistPortalStatus::NotActivated;
        }

        return $this->activationService->resolvePortalAccessBadge($patientUser) === PortalAccessBadge::Active
            ? TherapistPortalStatus::Active
            : TherapistPortalStatus::NotActivated;
    }

    public function applyFilter(
        Builder $query,
        ?string $filter,
        string $qualifiedAccountClaimedAtColumn = 'users.account_claimed_at',
    ): void {
        if ($filter === TherapistPortalStatus::Active->value) {
            $query->whereNotNull($qualifiedAccountClaimedAtColumn);

            return;
        }

        if ($filter === TherapistPortalStatus::NotActivated->value) {
            $query->whereNull($qualifiedAccountClaimedAtColumn);
        }
    }
}
