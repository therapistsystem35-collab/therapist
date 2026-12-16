<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Services;

use App\Domains\Subscriptions\Enums\SubscriptionStatus;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Repositories\SubscriptionRepository;
use App\Domains\Subscriptions\Support\PlatformMoney;
use App\Domains\Subscriptions\Support\SubscriptionPlanPricing;
use App\Domains\Subscriptions\Support\SubscriptionTableRowFormatter;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;

final class TherapistSubscriptionAccountService
{
    public function __construct(
        private readonly SubscriptionRepository $subscriptionRepository,
        private readonly SubscriptionRenewalGate $renewalGate,
    ) {}

    public function buildAccountContext(User $therapistUser): array
    {
        $therapistUser->loadMissing('therapistProfile');

        $endsAt = $therapistUser->therapistProfile?->subscription_ends_at;
        $hasActiveSubscription = $endsAt !== null && $endsAt->isFuture();

        $latestSubscription = $this->subscriptionRepository->findLatestPlanSubscriptionForTherapist((int) $therapistUser->id)
            ?? $this->subscriptionRepository->findLatestForTherapist((int) $therapistUser->id);

        $latestPlanSubscription = $this->subscriptionRepository->findLatestPlanSubscriptionForTherapist((int) $therapistUser->id);
        $isCancelledGracePeriod = $latestPlanSubscription !== null
            && $latestPlanSubscription->status === SubscriptionStatus::Cancelled
            && $hasActiveSubscription;

        $canCancelSubscription = $hasActiveSubscription
            && $this->subscriptionRepository->findLatestCancellablePlanSubscriptionForTherapist((int) $therapistUser->id) !== null;

        // Days with no plan record came from an admin: there is a date to show, but no plan.
        $adminGranted = $latestPlanSubscription === null && $endsAt !== null;

        $currentPlan = $latestSubscription !== null && ! $adminGranted
            ? $this->formatCurrentPlan($latestSubscription, $hasActiveSubscription, $isCancelledGracePeriod)
            : null;

        return [
            'has_active_subscription' => $hasActiveSubscription,
            'subscription_ends_at' => $endsAt?->toIso8601String(),
            'subscription_ends_at_label' => $endsAt?->format('M j, Y'),
            'days_remaining' => $this->resolveDaysRemaining($endsAt),
            'can_cancel_subscription' => $canCancelSubscription,
            'is_cancelled_grace_period' => $isCancelledGracePeriod,
            // The page reads this as the date access lasts to after a cancel: the end date itself.
            'cancellation_grace_ends_at_label' => (string) $endsAt?->format('M j, Y'),
            'renewal_opens_at_label' => $this->renewalGate->renewalOpensAt($therapistUser)?->format('M j, Y'),
            'renewal_opens_at_time_label' => $this->renewalGate->renewalOpensAt($therapistUser)?->format('g:i A'),
            'admin_granted' => $adminGranted,
            'current_plan_id' => $latestPlanSubscription?->plan_id !== null
                ? (int) $latestPlanSubscription->plan_id
                : null,
            'current_plan_name' => $currentPlan['plan_name'] ?? null,
            'current_plan' => $currentPlan,
        ];
    }

    /**
     * @return array{
     *     plan_name: string,
     *     duration_months: int|null,
     *     duration_label: string,
     *     total_price_label: string,
     *     display_price_label: string,
     *     supporting_price_label: string,
     *     status_label: string,
     *     registered_at_label: string,
     *     max_patients: int|null,
     *     max_storage_label: string|null,
     * }|null
     */
    private function formatCurrentPlan(Subscription $subscription, bool $hasActiveSubscription, bool $isCancelledGracePeriod): array
    {
        $planJson = is_array($subscription->plan_json) ? $subscription->plan_json : [];
        $planName = SubscriptionTableRowFormatter::truncate(
            $this->resolvePlanName($subscription),
            80,
        )['text'];

        $maxPatients = $subscription->plan?->max_patients
            ?? (isset($planJson['max_patients']) ? (int) $planJson['max_patients'] : null);
        $maxStorageMb = $subscription->plan?->max_storage_mb
            ?? (isset($planJson['max_storage_mb']) ? (int) $planJson['max_storage_mb'] : null);

        $statusLabel = match (true) {
            $isCancelledGracePeriod => 'Cancelled',
            ! $hasActiveSubscription && $subscription->status === SubscriptionStatus::Active => 'Expired',
            default => SubscriptionTableRowFormatter::resolveStatus($subscription)['label'],
        };

        return [
            'plan_name' => $planName !== '—' ? $planName : 'Current plan',
            'duration_months' => $subscription->duration !== null ? (int) $subscription->duration : null,
            'duration_label' => SubscriptionTableRowFormatter::formatDuration($subscription->duration),
            'total_price_label' => PlatformMoney::format($subscription->total_price),
            'display_price_label' => $this->formatSubscriptionDisplayPrice($subscription),
            'supporting_price_label' => $this->formatSubscriptionSupportingPrice($subscription),
            'status_label' => $statusLabel,
            'registered_at_label' => $subscription->created_at?->format('M j, Y') ?? '—',
            'max_patients' => $maxPatients,
            'max_storage_label' => $maxStorageMb !== null
                ? SubscriptionPlanPricing::formatStorage($maxStorageMb)
                : null,
        ];
    }

    private function resolvePlanName(Subscription $subscription): string
    {
        if ($subscription->plan_id === null) {
            $planJson = $subscription->plan_json;

            if (is_array($planJson) && ($planJson['type'] ?? null) === 'manual_extension') {
                $days = (int) ($planJson['days_added'] ?? 0);

                return $days > 0
                    ? 'Manual extension ('.$days.' days)'
                    : 'Manual extension';
            }

            return 'Manual extension';
        }

        return $subscription->plan?->name
            ?? (is_array($subscription->plan_json) ? (string) ($subscription->plan_json['name'] ?? '—') : '—');
    }

    private function formatSubscriptionDisplayPrice(Subscription $subscription): string
    {
        $duration = (int) ($subscription->duration ?? 0);
        $total = (float) $subscription->total_price;

        if ($duration === 12) {
            return PlatformMoney::format(
                SubscriptionPlanPricing::monthlyEquivalent($total, $duration),
            );
        }

        return PlatformMoney::format($total);
    }

    private function formatSubscriptionSupportingPrice(Subscription $subscription): string
    {
        $duration = (int) ($subscription->duration ?? 0);
        $total = PlatformMoney::format($subscription->total_price);

        return $duration === 12
            ? 'billed annually · '.$total
            : 'billed monthly';
    }

    private function resolveDaysRemaining(?Carbon $endsAt): ?int
    {
        if ($endsAt === null || $endsAt->isPast()) {
            return null;
        }

        return (int) now()->startOfDay()->diffInDays($endsAt->copy()->startOfDay(), false);
    }
}
