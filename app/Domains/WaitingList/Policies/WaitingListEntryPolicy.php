<?php

declare(strict_types=1);

namespace App\Domains\WaitingList\Policies;

use App\Domains\Users\Models\User;
use App\Domains\WaitingList\Models\WaitingListEntry;

final class WaitingListEntryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, WaitingListEntry $waitingListEntry): bool
    {
        return $user->isAdmin();
    }
}
