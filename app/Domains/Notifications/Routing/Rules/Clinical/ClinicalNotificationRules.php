<?php

declare(strict_types=1);

namespace App\Domains\Notifications\Routing\Rules\Clinical;

use App\Domains\Notifications\Contracts\NotifiableEvent;
use App\Domains\Notifications\Enums\Clinical\ClinicalNotificationType;

final class ClinicalNotificationRules
{
    /**
     * @return list<string>
     */
    public function resolve(NotifiableEvent $event): array
    {
        if (! $event->getType() instanceof ClinicalNotificationType) {
            return [];
        }

        return ['therapist'];
    }
}
