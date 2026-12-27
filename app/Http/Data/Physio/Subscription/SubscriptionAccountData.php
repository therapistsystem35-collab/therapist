<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Subscription;

use App\Core\Support\EncryptedId;
use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The therapist's term: end date, grace, renewal window and current plan. */
#[MapName(SnakeCaseMapper::class)]
final class SubscriptionAccountData extends Data
{
    public function __construct(
        public bool $hasActiveSubscription,
        /** ISO 8601 with offset, null when the account never had a term. */
        public ?string $subscriptionEndsAt,
        public ?string $subscriptionEndsAtLabel,
        public ?int $daysRemaining,
        public bool $canCancelSubscription,
        public bool $isCancelledGracePeriod,
        public string $cancellationGraceEndsAtLabel,
        /** "Jul 17, 2026" while the running plan locks renewal, else null. */
        public ?string $renewalOpensAtLabel,
        /** "6:00 PM": renewal opens to the minute. */
        public ?string $renewalOpensAtTimeLabel,
        /** Days from an admin with no plan record: show the end date, not "no plan". */
        public bool $adminGranted,
        public ?string $currentPlanId,
        public ?string $currentPlanName,
        public ?SubscriptionCurrentPlanData $currentPlan,
    ) {}

    /** @param  array<string, mixed>  $account  TherapistSubscriptionAccountService context */
    public static function forAccount(array $account): self
    {
        $planId = $account['current_plan_id'] ?? null;

        return self::from([
            ...$account,
            'current_plan_id' => is_numeric($planId) ? EncryptedId::encode((int) $planId) : null,
        ]);
    }
}
