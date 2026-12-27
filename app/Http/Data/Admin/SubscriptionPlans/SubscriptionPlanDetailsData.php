<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\SubscriptionPlans;

use App\Core\Support\EncryptedId;
use App\Domains\Subscriptions\Enums\DiscountType;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Models\Subscription;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Presenters\SubscriptionPlanLabels;
use App\Domains\Subscriptions\Requests\AdminSubscriptionPlanRules;
use App\Domains\Subscriptions\Support\SubscriptionPlanFormMapper;
use App\Http\Data\Shared\OptionData;
use App\Http\Resources\PageMeta;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/admin/subscription-plans/{plan}/details: one plan, its subscriptions and discounts. */
#[MapOutputName(SnakeCaseMapper::class)]
final class SubscriptionPlanDetailsData extends Data
{
    /**
     * @param  list<PlanSubscriptionRowData>  $subscriptions
     * @param  list<PlanDiscountRowData>  $discounts
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $priceLabel,
        public bool $isActive,
        public int $maxPatients,
        public string $storageLabel,
        public string $billingPeriods,
        public string $desc,
        public bool $canDelete,
        public PlanEditData $edit,
        public array $subscriptions,
        public array $discounts,
        public PlanDetailsMetaData $meta,
    ) {}

    /**
     * @param  LengthAwarePaginator<int, Subscription>  $subscriptions
     * @param  Collection<int, DiscountSubscriptionPlan>  $discounts
     */
    public static function forPlan(SubscriptionPlan $plan, LengthAwarePaginator $subscriptions, Collection $discounts, int $discountTotal, bool $hasActiveDiscount, bool $canDelete): self
    {
        return new self(
            id: EncryptedId::encode((int) $plan->id),
            name: (string) $plan->name,
            priceLabel: SubscriptionPlanLabels::money((float) $plan->price),
            isActive: (bool) $plan->is_active,
            maxPatients: (int) $plan->max_patients,
            storageLabel: SubscriptionPlanLabels::storage((int) $plan->max_storage_mb),
            billingPeriods: SubscriptionPlanLabels::planBillingPeriods($plan),
            desc: (string) ($plan->desc ?? ''),
            canDelete: $canDelete,
            edit: PlanEditData::from(array_diff_key(SubscriptionPlanFormMapper::planToRowPayload($plan), ['id' => true])),
            subscriptions: array_map(PlanSubscriptionRowData::forSubscription(...), array_values($subscriptions->items())),
            discounts: $discounts->map(static fn (DiscountSubscriptionPlan $discount): PlanDiscountRowData => PlanDiscountRowData::forDiscount($discount))->values()->all(),
            meta: new PlanDetailsMetaData(
                featureCatalog: PlanFeatureCatalogData::build(),
                discountConstraints: AdminSubscriptionPlanRules::discountConstraints((float) $plan->price),
                discountTotal: $discountTotal,
                hasActiveDiscount: $hasActiveDiscount,
                discountTypes: array_map(static fn (DiscountType $type): OptionData => new OptionData($type->value, $type->label()), DiscountType::cases()),
                subscriptions: PageMeta::of($subscriptions),
            ),
        );
    }
}
