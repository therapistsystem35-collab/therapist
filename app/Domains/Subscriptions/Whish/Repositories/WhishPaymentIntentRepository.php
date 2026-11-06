<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Whish\Repositories;

use App\Domains\Subscriptions\Whish\Models\WhishPaymentIntent;
use Illuminate\Support\Collection;

final class WhishPaymentIntentRepository
{
    public function findByExternalId(string $externalId): ?WhishPaymentIntent
    {
        return WhishPaymentIntent::query()->where('external_id', $externalId)->first();
    }

    public function latest(): ?WhishPaymentIntent
    {
        return WhishPaymentIntent::query()->latest('id')->first();
    }

    /** @return Collection<int, WhishPaymentIntent> */
    public function recent(int $limit): Collection
    {
        return WhishPaymentIntent::query()->latest('id')->limit($limit)->get();
    }
}
