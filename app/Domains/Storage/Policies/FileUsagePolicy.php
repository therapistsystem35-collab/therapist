<?php

declare(strict_types=1);

namespace App\Domains\Storage\Policies;

use App\Domains\Storage\Models\FileUsage;
use App\Domains\Users\Models\User;

final class FileUsagePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isPhysioTherapist();
    }

    public function view(User $user, FileUsage $fileUsage): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $this->ownsAsUploader($user, $fileUsage);
    }

    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isPhysioTherapist();
    }

    public function delete(User $user, FileUsage $fileUsage): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $this->ownsAsUploader($user, $fileUsage);
    }

    private function ownsAsUploader(User $user, FileUsage $fileUsage): bool
    {
        if (! $user->isPhysioTherapist()) {
            return false;
        }

        return (int) $fileUsage->uploaded_by === (int) $user->id;
    }
}
