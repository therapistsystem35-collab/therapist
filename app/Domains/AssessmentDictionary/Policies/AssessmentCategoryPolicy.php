<?php

declare(strict_types=1);

namespace App\Domains\AssessmentDictionary\Policies;

use App\Domains\AssessmentDictionary\Models\AssessmentCategory;
use App\Domains\Users\Models\User;

/**
 * Active admins manage the dictionary; active physiotherapists read it; nobody else (patients included) sees it.
 */
final class AssessmentCategoryPolicy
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
        return self::reader($user);
    }

    public function view(User $user, AssessmentCategory $category): bool
    {
        return self::reader($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, AssessmentCategory $category): bool
    {
        return false;
    }

    public function delete(User $user, AssessmentCategory $category): bool
    {
        return false;
    }

    /** An active physiotherapist: read and download only. */
    public static function reader(User $user): bool
    {
        return (bool) $user->is_active && $user->isPhysioTherapist();
    }
}
