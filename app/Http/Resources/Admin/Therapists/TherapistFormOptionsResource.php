<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Therapists;

use App\Core\Support\EncryptedId;
use App\Domains\Patients\Support\PhoneCountryHelper;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * Pickers of the admin therapist create and assign-plan forms.
 */
final class TherapistFormOptionsResource extends JsonResource
{
    /**
     * @param  Collection<int, SubscriptionPlan>  $plans  Active plans
     * @param  array<int, DiscountSubscriptionPlan>  $discounts  Live discount keyed by plan id
     */
    public function __construct(Collection $plans, private readonly array $discounts)
    {
        parent::__construct($plans);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Collection<int, SubscriptionPlan> $plans */
        $plans = $this->resource;

        return [
            'plans' => $plans->map(
                fn (SubscriptionPlan $plan): array => (new TherapistPlanOptionResource($plan, $this->discounts[(int) $plan->id] ?? null))->resolve($request),
            )->values()->all(),
            'phone_countries' => PhoneCountryHelper::options(),
        ];
    }

    /**
     * The directory's plan filter.
     *
     * @param  Collection<int, SubscriptionPlan>  $plans
     * @return list<array{id: string, name: string}>
     */
    public static function filterOptions(Collection $plans): array
    {
        return $plans->map(static fn (SubscriptionPlan $plan): array => [
            'id' => EncryptedId::encode((int) $plan->id),
            'name' => TherapistPlanOptionResource::planName($plan),
        ])->values()->all();
    }
}
