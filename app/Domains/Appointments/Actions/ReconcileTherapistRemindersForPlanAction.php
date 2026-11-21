<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\Support\AppointmentReminderEligibility;
use App\Domains\Subscriptions\Support\TherapistSubscriptionGuard;
use App\Domains\Users\Models\User;

/**
 * Brings a therapist's upcoming reminders in line with what their plan grants now. With reminders
 * (the plan includes them and the subscription is not hard-locked; the post-expiry grace still
 * counts as having them), appointments that have none are armed. Without, armed reminders are
 * cancelled. Safe to run again: armed rows are left armed, cleared rows stay cleared.
 */
final class ReconcileTherapistRemindersForPlanAction
{
    public function __construct(
        private readonly AppointmentReminderEligibility $reminderEligibility,
        private readonly RearmTherapistUpcomingRemindersAction $rearmUpcomingReminders,
        private readonly CancelTherapistUpcomingRemindersAction $cancelUpcomingReminders,
    ) {}

    public function execute(int $therapistUserId): void
    {
        $therapist = User::query()
            ->with('therapistProfile')
            ->find($therapistUserId);

        if (! $therapist instanceof User) {
            return;
        }

        if ($this->reminderEligibility->sendsReminders($therapistUserId)
            && ! TherapistSubscriptionGuard::isLockedOut($therapist)) {
            $this->rearmUpcomingReminders->executeForPlanChange($therapistUserId);

            return;
        }

        $this->cancelUpcomingReminders->execute($therapistUserId);
    }
}
