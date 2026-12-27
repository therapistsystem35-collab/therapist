<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Therapists;

use App\Core\Support\EncryptedId;
use App\Domains\Subscriptions\Models\DiscountSubscriptionPlan;
use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Http\Data\Shared\NamedOptionData;
use App\Http\Data\Shared\PhoneCountryData;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/admin/therapists/options: the plans the add-therapist form can assign, and the phone codes. */
#[MapOutputName(SnakeCaseMapper::class)]
final class TherapistFormOptionsData extends Data
{
    /**
     * @param  list<PlanOptionData>  $plans
     * @param  list<PhoneCountryData>  $phoneCountries
     */
    public function __construct(
        public array $plans,
        public array $phoneCountries,
    ) {}

    /**
     * @param  Collection<int, SubscriptionPlan>  $plans
     * @param  array<int, DiscountSubscriptionPlan>  $discounts  by plan id
     */
    public static function forPlans(Collection $plans, array $discounts): self
    {
        return new self(
            plans: $plans->map(static fn (SubscriptionPlan $plan): PlanOptionData => PlanOptionData::forPlan($plan, $discounts[(int) $plan->id] ?? null))->values()->all(),
            phoneCountries: PhoneCountryData::options(),
        );
    }

    /**
     * The plan filter of the therapist list.
     *
     * @param  Collection<int, SubscriptionPlan>  $plans
     * @return list<NamedOptionData>
     */
    public static function filterOptions(Collection $plans): array
    {
        return $plans->map(static fn (SubscriptionPlan $plan): NamedOptionData => new NamedOptionData(EncryptedId::encode((int) $plan->id), PlanOptionData::planName($plan)))->values()->all();
    }
}
