<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Broadcast;

use App\Core\Support\EncryptedId;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * The broadcast modal's options: the active plans of the "therapists on plan" audience.
 */
final class BroadcastOptionsResource extends JsonResource
{
    /**
     * @return array{plans: list<array{id: string, name: string}>}
     */
    public function toArray(Request $request): array
    {
        /** @var Collection<int, SubscriptionPlan> $plans */
        $plans = $this->resource;

        return [
            'plans' => $plans->map(static fn (SubscriptionPlan $plan): array => [
                'id' => EncryptedId::encode((int) $plan->id),
                'name' => (string) $plan->name,
            ])->values()->all(),
        ];
    }
}
