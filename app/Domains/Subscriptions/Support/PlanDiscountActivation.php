<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Support;

use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Repositories\DiscountSubscriptionPlanRepository;
use Illuminate\Support\Carbon;

/**
 * One owner for "may this plan gain an active discount?"
 * Callers map the message onto a field error or a notification.
 */
final class PlanDiscountActivation
{
    public const string ALREADY_ACTIVE = 'This plan already has an active discount. Deactivate it before creating a new one.';

    public const string ANOTHER_ACTIVE = 'Another discount is already active for this plan. Deactivate it first.';

    public const string EXPIRED = 'This discount has expired. Update its expiry date before activating it.';

    public function __construct(
        private readonly DiscountSubscriptionPlanRepository $discounts,
    ) {}

    public function creationBlock(int $planId): ?string
    {
        return $this->discounts->hasActiveDiscount($planId) ? self::ALREADY_ACTIVE : null;
    }

    public function activationBlock(int $planId, DiscountSubscriptionPlan $discount): ?string
    {
        if ($this->discounts->hasActiveDiscount($planId, (int) $discount->id)) {
            return self::ANOTHER_ACTIVE;
        }

        if (self::isExpired($discount)) {
            return self::EXPIRED;
        }

        return null;
    }

    public static function isExpired(DiscountSubscriptionPlan $discount): bool
    {
        return $discount->expiry_date !== null && $discount->expiry_date->isBefore(Carbon::today());
    }
}
