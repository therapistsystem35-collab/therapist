<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Recipients;

use App\Domains\Notifications\Contracts\NotifiableEvent;
use App\Domains\Notifications\Contracts\NotificationRecipient;

final class PatientRecipientResolver implements NotificationRecipient
{
    public function resolve(NotifiableEvent $event): ?int
    {
        // Phase 2 — patient portal notifications not yet implemented
        return null;
    }
}
