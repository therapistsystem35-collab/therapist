<?php

declare(strict_types=1);

namespace App\Domains\Exports\Policies;

use App\Domains\Exports\Models\AdminExportRequest;
use App\Domains\Users\Models\User;

final class AdminExportRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, AdminExportRequest $exportRequest): bool
    {
        return $this->owns($user, $exportRequest);
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function download(User $user, AdminExportRequest $exportRequest): bool
    {
        return $this->owns($user, $exportRequest);
    }

    private function owns(User $user, AdminExportRequest $exportRequest): bool
    {
        if (! $user->isAdmin()) {
            return false;
        }

        $userId = (int) $user->id;

        return (int) $exportRequest->admin_id === $userId
            || (int) $exportRequest->requested_by === $userId;
    }
}
