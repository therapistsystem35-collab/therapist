<?php

declare(strict_types=1);

namespace App\Domains\Users\Support;

use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;

/**
 * The user that system-made records (notifications, audit rows) name as their sender:
 * the first admin account, or null when there is none.
 */
final class SystemActor
{
    public static function userId(): ?int
    {
        $id = User::query()
            ->where('role', UserRole::Admin->value)
            ->value('id');

        return $id !== null ? (int) $id : null;
    }
}
