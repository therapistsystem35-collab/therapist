<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\SubscriptionPlans;

use App\Core\Support\EncryptedId;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Presenters\SubscriptionPlanLabels;
use App\Domains\Subscriptions\Support\SubscriptionPlanFormMapper;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One plan on the admin plans page. */
#[MapOutputName(SnakeCaseMapper::class)]
final class AdminPlanCardData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public string $desc,
        public string $priceLabel,
        public string $storageLabel,
        public int $maxPatients,
        public bool $isActive,
        #[MapOutputName('has_1_month')]
        public bool $has1Month,
        #[MapOutputName('has_12_month')]
        public bool $has12Month,
        public PlanEditData $edit,
    ) {}

    public static function forPlan(SubscriptionPlan $plan): self
    {
        $edit = PlanEditData::from(array_diff_key(SubscriptionPlanFormMapper::planToRowPayload($plan), ['id' => true]));

        return new self(
            id: EncryptedId::encode((int) $plan->id),
            name: $edit->name,
            desc: $edit->desc !== '' ? $edit->desc : 'Subscription tier',
            priceLabel: SubscriptionPlanLabels::money((float) $plan->price),
            storageLabel: SubscriptionPlanLabels::storage((int) $plan->max_storage_mb),
            maxPatients: (int) $plan->max_patients,
            isActive: $edit->isActive,
            has1Month: $edit->has1Month,
            has12Month: $edit->has12Month,
            edit: $edit,
        );
    }
}
