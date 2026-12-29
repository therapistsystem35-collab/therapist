<?php

declare(strict_types=1);

namespace App\Http\Data\Shared;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** Where a physio stands with the subscription (TherapistSubscriptionGuard). */
#[MapOutputName(SnakeCaseMapper::class)]
final class MeSubscriptionData extends Data
{
    public function __construct(
        public bool $lockedOut,
        public bool $inGrace,
        public bool $canUsePanelFeatures,
    ) {}
}
