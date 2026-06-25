<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Routing\Rules\Discipline;

use App\Domains\Notifications\Contracts\NotifiableEvent;
use App\Domains\Notifications\Enums\Discipline\PhysioNotificationType;

final class PhysioNotificationRules
{
    /**
     * @return list<string>
     */
    public function resolve(NotifiableEvent $event): array
    {
        if (! $event->getType() instanceof PhysioNotificationType) {
            return [];
        }

        return ['therapist'];
    }
}
