<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Jobs;

use App\Domains\Subscriptions\Events\TherapistPlanChanged;
use App\Domains\Subscriptions\Repositories\SubscriptionRepository;
use App\Domains\Subscriptions\Services\FeatureAccessService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Event;
use Throwable;

/**
 * A plan's automation grant was edited: fires TherapistPlanChanged for every therapist whose
 * current plan it is, so each one's reminders are reconciled with what the plan now grants.
 */
final class DispatchTherapistPlanChangedForPlanJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public function __construct(public readonly int $subscriptionPlanId) {}

    public function handle(SubscriptionRepository $subscriptionRepository): void
    {
        // The edit busts this cache too; busting again here means the reconcile never reads the
        // old grant, whatever order the plan-updated listeners ran in.
        FeatureAccessService::bustPlanFeaturesCache($this->subscriptionPlanId);

        foreach ($subscriptionRepository->findTherapistUserIdsWithCurrentPlan($this->subscriptionPlanId) as $therapistUserId) {
            // One therapist's failure is reported and does not stop the others.
            try {
                Event::dispatch(new TherapistPlanChanged($therapistUserId));
            } catch (Throwable $failure) {
                report($failure);
            }
        }
    }
}
