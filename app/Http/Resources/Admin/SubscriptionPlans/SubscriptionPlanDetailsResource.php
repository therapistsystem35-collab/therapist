<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\SubscriptionPlans;

use App\Core\Support\EncryptedId;
use App\Domains\Subscriptions\Enums\DiscountType;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Presenters\SubscriptionPlanLabels;
use App\Domains\Subscriptions\Requests\AdminSubscriptionPlanRules;
use App\Domains\Subscriptions\Support\SubscriptionPlanFormMapper;
use App\Http\Resources\PageMeta;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * GET /api/admin/subscription-plans/{plan}/details: limits, one page of subscriptions and the
 * filtered discounts of a plan.
 *
 * @mixin SubscriptionPlan
 */
final class SubscriptionPlanDetailsResource extends JsonResource
{
    /**
     * @param  Collection<int, DiscountSubscriptionPlan>  $discounts
     */
    public function __construct(
        SubscriptionPlan $plan,
        private readonly LengthAwarePaginator $subscriptions,
        private readonly Collection $discounts,
        private readonly int $discountTotal,
        private readonly bool $hasActiveDiscount,
        private readonly bool $canDelete,
    ) {
        parent::__construct($plan);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var SubscriptionPlan $plan */
        $plan = $this->resource;

        return [
            'id' => EncryptedId::encode((int) $plan->id),
            'name' => (string) $plan->name,
            'price_label' => SubscriptionPlanLabels::money((float) $plan->price),
            'is_active' => (bool) $plan->is_active,
            'max_patients' => (int) $plan->max_patients,
            'storage_label' => SubscriptionPlanLabels::storage((int) $plan->max_storage_mb),
            'billing_periods' => SubscriptionPlanLabels::planBillingPeriods($plan),
            'desc' => (string) ($plan->desc ?? ''),
            'can_delete' => $this->canDelete,
            'edit' => array_diff_key(SubscriptionPlanFormMapper::planToRowPayload($plan), ['id' => true]),
            'subscriptions' => PlanSubscriptionRowResource::collection(collect($this->subscriptions->items()))->resolve($request),
            'discounts' => PlanDiscountRowResource::collection($this->discounts->values())->resolve($request),
            'meta' => [
                'feature_catalog' => PlanFeatureCatalogPayload::build(),
                'discount_constraints' => AdminSubscriptionPlanRules::discountConstraints((float) $plan->price),
                'discount_total' => $this->discountTotal,
                'has_active_discount' => $this->hasActiveDiscount,
                'discount_types' => array_map(
                    static fn (DiscountType $type): array => ['value' => $type->value, 'label' => $type->label()],
                    DiscountType::cases(),
                ),
                'subscriptions' => PageMeta::of($this->subscriptions),
            ],
        ];
    }
}
