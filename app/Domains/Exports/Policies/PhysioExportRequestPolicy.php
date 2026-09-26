<?php

declare(strict_types=1);

namespace App\Domains\Exports\Policies;

use App\Domains\Exports\Models\PhysioExportRequest;
use App\Domains\Users\Models\User;

final class PhysioExportRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isPhysioTherapist();
    }

    public function view(User $user, PhysioExportRequest $exportRequest): bool
    {
        return $this->owns($user, $exportRequest);
    }

    public function create(User $user): bool
    {
        return $user->isPhysioTherapist();
    }

    public function download(User $user, PhysioExportRequest $exportRequest): bool
    {
        return $this->owns($user, $exportRequest);
    }

    private function owns(User $user, PhysioExportRequest $exportRequest): bool
    {
        if (! $user->isPhysioTherapist()) {
            return false;
        }

        $userId = (int) $user->id;

        return (int) $exportRequest->therapist_id === $userId
            || (int) $exportRequest->requested_by === $userId;
    }
}
