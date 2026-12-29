<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Subscription;

use App\Domains\Therapists\Support\TherapistUsageFormatter;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/physio/subscription: the plan page. */
#[MapOutputName(SnakeCaseMapper::class)]
final class PhysioSubscriptionData extends Data
{
    /**
     * @param  list<int>  $periods  billing periods in months
     * @param  list<SubscriptionPlanCardData>  $plans
     */
    public function __construct(
        public bool $plansPurchaseEnabled,
        public bool $subscribeLocked,
        public string $subscribeLockedMessage,
        public SubscriptionAccountData $account,
        public SubscriptionUsageData $usage,
        public SubscriptionTrendsData $trends,
        public PatientCapacityData $patientCapacity,
        public array $periods,
        public array $plans,
        public int $maximumYearlySaving,
        public string $contactUrl,
        public ?WhishFlashData $whishFlash,
        /** whish, demo or contact (online payment unavailable: nothing may start a checkout) */
        public string $checkoutMode,
    ) {}

    /**
     * @param  array<string, mixed>  $account  TherapistSubscriptionAccountService context
     * @param  array<string, mixed>  $usage
     * @param  array<string, mixed>  $trends
     * @param  list<int>  $periods
     * @param  list<array<string, mixed>>  $plans  TherapistPlanChoicesPresenter plans
     * @param  array{type: string, message: string}|null  $whishFlash
     */
    public static function forPage(
        bool $purchaseEnabled,
        bool $subscribeLocked,
        string $subscribeLockedMessage,
        array $account,
        array $usage,
        array $trends,
        int $extraPatients,
        array $periods,
        array $plans,
        int $maximumYearlySaving,
        string $contactUrl,
        ?array $whishFlash,
        string $checkoutMode,
    ): self {
        $base = isset($account['current_plan']['max_patients']) ? (int) $account['current_plan']['max_patients'] : null;
        $effective = $usage['patients']['max'] ?? null;
        $effective = is_numeric($effective) ? (int) $effective : null;

        return new self(
            plansPurchaseEnabled: $purchaseEnabled,
            subscribeLocked: $subscribeLocked,
            subscribeLockedMessage: $subscribeLockedMessage,
            account: SubscriptionAccountData::forAccount($account),
            usage: SubscriptionUsageData::from($usage),
            trends: SubscriptionTrendsData::from($trends),
            patientCapacity: new PatientCapacityData(
                base: $base,
                extra: $extraPatients,
                effective: $effective,
                label: TherapistUsageFormatter::formatPatientLimitBreakdown($base, TherapistUsageFormatter::isUnlimited($base), $extraPatients, $effective),
            ),
            periods: $periods,
            plans: array_map(SubscriptionPlanCardData::forPlan(...), $plans),
            maximumYearlySaving: $maximumYearlySaving,
            contactUrl: $contactUrl,
            whishFlash: $whishFlash === null ? null : WhishFlashData::from($whishFlash),
            checkoutMode: $checkoutMode,
        );
    }
}
