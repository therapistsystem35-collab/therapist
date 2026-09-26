<?php

declare(strict_types=1);

namespace App\Domains\Exports\Policies;

use App\Domains\Exports\Models\TherapistExportRequest;
use App\Domains\Users\Models\User;

/**
 * Admin-only therapist ZIP exports (full caseload dump).
 */
final class TherapistExportRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, TherapistExportRequest $exportRequest): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function download(User $user, TherapistExportRequest $exportRequest): bool
    {
        return $user->isAdmin();
    }
}
