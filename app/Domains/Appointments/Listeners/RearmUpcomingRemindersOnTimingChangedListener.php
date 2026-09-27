<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Listeners;

use App\Domains\Appointments\Actions\RearmTherapistUpcomingRemindersAction;
use App\Domains\Therapists\Events\TherapistReminderTimingChanged;

/**
 * Sync on purpose — Settings save expects re-arm before the HTTP response
 * (same timing as the former in-process Action call).
 */
final class RearmUpcomingRemindersOnTimingChangedListener
{
    public function __construct(
        private readonly RearmTherapistUpcomingRemindersAction $rearmUpcomingReminders,
    ) {}

    public function handle(TherapistReminderTimingChanged $event): void
    {
        $actorId = $event->actorId ?? $event->therapistUserId;

        $this->rearmUpcomingReminders->execute($event->therapistUserId, $actorId);
    }
}
