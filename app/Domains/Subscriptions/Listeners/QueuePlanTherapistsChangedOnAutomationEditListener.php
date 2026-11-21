<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Listeners;

use App\Domains\Subscriptions\Events\SubscriptionPlanUpdated;
use App\Domains\Subscriptions\Jobs\DispatchTherapistPlanChangedForPlanJob;

/**
 * An admin turned a plan's automation on or off: every therapist on that plan gained or lost
 * reminders without any write of their own. A queued job tells each of them, so a plan with many
 * therapists never holds up the admin's save. Any other plan edit is ignored.
 */
final class QueuePlanTherapistsChangedOnAutomationEditListener
{
    public function handle(SubscriptionPlanUpdated $event): void
    {
        if ($event->previousFeatures === null || $event->currentFeatures === null) {
            return;
        }

        $before = (bool) ($event->previousFeatures['automation_enabled'] ?? false);
        $after = (bool) ($event->currentFeatures['automation_enabled'] ?? false);

        if ($before === $after) {
            return;
        }

        DispatchTherapistPlanChangedForPlanJob::dispatch($event->subscriptionPlanId)->afterCommit();
    }
}
