<?php

declare(strict_types=1);

namespace App\Domains\Automation\Policies;

use App\Domains\Automation\Models\OutboundMessage;
use App\Domains\Users\Models\User;

/** Outbound message log rows are operational data: admins only, read only. */
final class OutboundMessagePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, OutboundMessage $message): bool
    {
        return $user->isAdmin();
    }
}
