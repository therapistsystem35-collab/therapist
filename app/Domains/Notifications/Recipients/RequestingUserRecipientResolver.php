<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Recipients;

use App\Domains\Notifications\Contracts\NotifiableEvent;
use App\Domains\Notifications\Contracts\NotificationRecipient;

final class RequestingUserRecipientResolver implements NotificationRecipient
{
    public function resolve(NotifiableEvent $event): ?int
    {
        return $event->getContextUserId();
    }
}
