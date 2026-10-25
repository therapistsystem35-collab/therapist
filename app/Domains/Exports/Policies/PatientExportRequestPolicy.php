<?php

declare(strict_types=1);

namespace App\Domains\Exports\Policies;

use App\Domains\Exports\Models\PatientExportRequest;
use App\Domains\Users\Models\User;

final class PatientExportRequestPolicy
{
    public function view(User $user, PatientExportRequest $exportRequest): bool
    {
        return $this->owns($user, $exportRequest);
    }

    public function create(User $user): bool
    {
        return $user->isPatient();
    }

    public function download(User $user, PatientExportRequest $exportRequest): bool
    {
        return $this->owns($user, $exportRequest);
    }

    private function owns(User $user, PatientExportRequest $exportRequest): bool
    {
        if (! $user->isPatient()) {
            return false;
        }

        $userId = (int) $user->id;

        return (int) $exportRequest->patient_user_id === $userId
            || (int) $exportRequest->requested_by === $userId;
    }
}
