<?php

declare(strict_types=1);

namespace App\Domains\AssessmentDictionary\Policies;

use App\Domains\AssessmentDictionary\Models\AssessmentFile;
use App\Domains\Users\Models\User;

/**
 * Same access as the categories: active admins manage, active physiotherapists view and download, nobody else.
 */
final class AssessmentFilePolicy
{
    public function before(User $user): ?bool
    {
        if ($user->isAdmin()) {
            return (bool) $user->is_active;
        }

        return null;
    }

    public function viewAny(User $user): bool
    {
        return AssessmentCategoryPolicy::reader($user);
    }

    public function view(User $user, AssessmentFile $file): bool
    {
        return AssessmentCategoryPolicy::reader($user);
    }

    public function download(User $user, AssessmentFile $file): bool
    {
        return AssessmentCategoryPolicy::reader($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, AssessmentFile $file): bool
    {
        return false;
    }

    public function delete(User $user, AssessmentFile $file): bool
    {
        return false;
    }
}
