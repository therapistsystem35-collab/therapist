<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Broadcast;

use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Http\Data\Shared\NamedOptionData;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Data;

/** GET /api/admin/notifications/broadcast: the plans a broadcast can target. */
final class BroadcastOptionsData extends Data
{
    /**
     * @param  list<NamedOptionData>  $plans
     */
    public function __construct(
        public array $plans,
    ) {}

    /** @param  Collection<int, SubscriptionPlan>  $plans */
    public static function forPlans(Collection $plans): self
    {
        return new self(NamedOptionData::forPlans($plans));
    }
}
