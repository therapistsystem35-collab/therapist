<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Listeners;

use App\Domains\Appointments\Actions\RearmTherapistUpcomingRemindersAction;
use App\Domains\Therapists\Events\TherapistTimezoneChanged;

/**
 * Sync on purpose, like the reminder-timing re-arm: Settings save expects
 * re-arm before the HTTP response.
 */
final class RearmUpcomingRemindersOnTimezoneChangedListener
{
    public function __construct(
        private readonly RearmTherapistUpcomingRemindersAction $rearmUpcomingReminders,
    ) {}

    public function handle(TherapistTimezoneChanged $event): void
    {
        $actorId = $event->actorId ?? $event->therapistUserId;

        $this->rearmUpcomingReminders->executeForTimezoneChange(
            $event->therapistUserId,
            $event->previousTimezone,
            $actorId,
        );
    }
}
