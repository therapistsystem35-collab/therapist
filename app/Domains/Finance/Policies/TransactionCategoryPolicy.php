<?php

declare(strict_types=1);

namespace App\Domains\Finance\Policies;

use App\Domains\Finance\Models\TransactionCategory;
use App\Domains\Users\Models\User;

final class TransactionCategoryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isPhysioTherapist();
    }

    public function view(User $user, TransactionCategory $category): bool
    {
        if (! $user->isPhysioTherapist()) {
            return false;
        }

        // System categories (therapist_id null) are readable by all physios.
        if ($category->therapist_id === null) {
            return true;
        }

        return (int) $category->therapist_id === (int) $user->id;
    }

    public function create(User $user): bool
    {
        return $user->isPhysioTherapist();
    }

    public function update(User $user, TransactionCategory $category): bool
    {
        return $this->ownsCustom($user, $category);
    }

    public function delete(User $user, TransactionCategory $category): bool
    {
        return $this->ownsCustom($user, $category);
    }

    private function ownsCustom(User $user, TransactionCategory $category): bool
    {
        if (! $user->isPhysioTherapist()) {
            return false;
        }

        if ($category->therapist_id === null) {
            return false;
        }

        return (int) $category->therapist_id === (int) $user->id;
    }
}
