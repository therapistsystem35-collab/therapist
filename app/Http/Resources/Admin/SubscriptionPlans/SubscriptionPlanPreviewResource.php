<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\SubscriptionPlans;

use App\Core\Support\EncryptedId;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * GET /api/admin/subscription-plans/preview: SubscriptionPlanPreviewService::buildPreviewPayload()
 * with public plan ids.
 */
final class SubscriptionPlanPreviewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array{periods: list<int>, plans: list<array<string, mixed>>} $payload */
        $payload = $this->resource;

        return [
            'periods' => $payload['periods'],
            'plans' => array_map(
                static fn (array $plan): array => ['id' => EncryptedId::encode((int) $plan['id'])] + $plan,
                $payload['plans'],
            ),
        ];
    }
}
