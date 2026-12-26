<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\SubscriptionPlans;

use App\Core\Support\EncryptedId;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Presenters\SubscriptionPlanLabels;
use App\Domains\Subscriptions\Support\SubscriptionPlanFormMapper;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One plan card on GET /api/admin/subscription-plans, with the values its edit form opens with.
 *
 * @mixin SubscriptionPlan
 */
final class SubscriptionPlanCardResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var SubscriptionPlan $plan */
        $plan = $this->resource;
        $edit = array_diff_key(SubscriptionPlanFormMapper::planToRowPayload($plan), ['id' => true]);

        return [
            'id' => EncryptedId::encode((int) $plan->id),
            'name' => $edit['name'],
            'desc' => $edit['desc'] !== '' ? $edit['desc'] : 'Subscription tier',
            'price_label' => SubscriptionPlanLabels::money((float) $plan->price),
            'storage_label' => SubscriptionPlanLabels::storage((int) $plan->max_storage_mb),
            'max_patients' => (int) $plan->max_patients,
            'is_active' => (bool) $edit['is_active'],
            'has_1_month' => (bool) $edit['has_1_month'],
            'has_12_month' => (bool) $edit['has_12_month'],
            'edit' => $edit,
        ];
    }
}
