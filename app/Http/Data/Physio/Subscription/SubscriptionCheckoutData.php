<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Subscription;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** POST /api/physio/subscription after a demo checkout. */
#[MapOutputName(SnakeCaseMapper::class)]
final class SubscriptionCheckoutData extends Data
{
    public function __construct(
        public SubscriptionThankYouData $thankYou,
    ) {}
}
