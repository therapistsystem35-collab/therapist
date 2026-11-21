<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Listeners;

use App\Domains\Appointments\Actions\ReconcileTherapistRemindersForPlanAction;
use App\Domains\Subscriptions\Events\TherapistPlanChanged;

/**
 * Sync on purpose, like the other reminder re-arm listeners. The event itself waits for the plan
 * write to commit, so this reads the new plan, and queue dispatch is afterCommit.
 */
final class ReconcileRemindersOnPlanChangedListener
{
    public function __construct(
        private readonly ReconcileTherapistRemindersForPlanAction $reconcileReminders,
    ) {}

    public function handle(TherapistPlanChanged $event): void
    {
        $this->reconcileReminders->execute($event->therapistUserId);
    }
}
