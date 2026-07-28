<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Policies;

use App\Domains\Users\Models\User;

final class NotificationPolicy
{
    public function broadcast(User $user): bool
    {
        return $user->isAdmin();
    }
}
