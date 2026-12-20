<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\SubscriptionPlans;

use App\Core\Support\EncryptedId;
use App\Domains\Subscriptions\Addons\Models\AddonCatalog;
use App\Domains\Subscriptions\Presenters\SubscriptionPlanLabels;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One add-on card on GET /api/admin/subscription-plans.
 *
 * @mixin AddonCatalog
 */
final class AddonCatalogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var AddonCatalog $addon */
        $addon = $this->resource;

        return [
            'id' => EncryptedId::encode((int) $addon->id),
            'name' => (string) $addon->name,
            'addon_key' => (string) $addon->addon_key,
            'is_active' => (bool) $addon->is_active,
            'price' => (string) $addon->price,
            'price_label' => SubscriptionPlanLabels::money((float) $addon->price),
        ];
    }
}
