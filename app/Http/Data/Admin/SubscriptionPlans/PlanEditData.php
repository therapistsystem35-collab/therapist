<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\SubscriptionPlans;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A plan in the edit form (SubscriptionPlanFormMapper::planToRowPayload without the id). */
#[MapName(SnakeCaseMapper::class)]
final class PlanEditData extends Data
{
    public function __construct(
        public string $name,
        public string $price,
        public int $maxPatients,
        public int|float $maxStorageGb,
        public string $desc,
        public bool $isActive,
        #[MapName('has_1_month')]
        public bool $has1Month,
        #[MapName('has_12_month')]
        public bool $has12Month,
        /** A trial plan's length; null for paid plans. */
        public ?int $durationDays,
        /** A free pilot: admin-assigned only, hidden from checkout and pricing, one per therapist. */
        public bool $isFreeTrial,
        public PlanEditFeaturesData $features,
    ) {}
}
