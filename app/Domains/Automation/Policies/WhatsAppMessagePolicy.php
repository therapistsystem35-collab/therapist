<?php

declare(strict_types=1);

namespace App\Domains\Automation\Policies;

use App\Domains\Automation\Models\WhatsAppMessage;
use App\Domains\Users\Models\User;

/**
 * The WhatsApp delivery log is written only by the send path and the Meta webhook. Nobody edits
 * it; only an admin may read it.
 */
final class WhatsAppMessagePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, WhatsAppMessage $message): bool
    {
        return $user->isAdmin();
    }
}
