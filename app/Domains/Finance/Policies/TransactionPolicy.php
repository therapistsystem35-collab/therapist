<?php

declare(strict_types=1);

namespace App\Domains\Finance\Policies;

use App\Domains\Finance\Models\Transaction;
use App\Domains\Users\Models\User;

final class TransactionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isPhysioTherapist();
    }

    /**
     * Load Income Statement stats/charts for the authenticated physio.
     */
    public function viewStatement(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function view(User $user, Transaction $transaction): bool
    {
        return $this->owns($user, $transaction);
    }

    public function create(User $user): bool
    {
        return $user->isPhysioTherapist();
    }

    public function update(User $user, Transaction $transaction): bool
    {
        return $this->owns($user, $transaction);
    }

    public function delete(User $user, Transaction $transaction): bool
    {
        return $this->owns($user, $transaction);
    }

    private function owns(User $user, Transaction $transaction): bool
    {
        if (! $user->isPhysioTherapist()) {
            return false;
        }

        return (int) $transaction->therapist_id === (int) $user->id;
    }
}
