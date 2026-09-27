<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Policies;

use App\Domains\Therapists\Models\QuotaLimit;
use App\Domains\Users\Models\User;

/**
 * Quota limits are Admin-managed adjustments on a therapist's patient/storage caps.
 * Physio therapists must not create/update/delete their own quota rows.
 */
final class QuotaLimitPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, QuotaLimit $quotaLimit): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, QuotaLimit $quotaLimit): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, QuotaLimit $quotaLimit): bool
    {
        return $user->isAdmin();
    }
}
