<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Recipients;

use App\Domains\Notifications\Contracts\NotifiableEvent;
use App\Domains\Notifications\Contracts\NotificationRecipient;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;

final class AdminRecipientResolver implements NotificationRecipient
{
    private ?int $cachedAdminUserId = null;

    public function resolve(NotifiableEvent $event): ?int
    {
        if ($this->cachedAdminUserId !== null) {
            return $this->cachedAdminUserId;
        }

        $id = User::query()
            ->where('role', UserRole::Admin->value)
            ->value('id');

        $this->cachedAdminUserId = $id !== null ? (int) $id : null;

        return $this->cachedAdminUserId;
    }
}
