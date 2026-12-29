<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Subscription;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The plan the therapist is on. */
#[MapName(SnakeCaseMapper::class)]
final class SubscriptionCurrentPlanData extends Data
{
    public function __construct(
        public string $planName,
        public ?int $durationMonths,
        public string $durationLabel,
        public string $totalPriceLabel,
        public string $displayPriceLabel,
        public string $supportingPriceLabel,
        public string $statusLabel,
        public string $registeredAtLabel,
        public ?int $maxPatients,
        public ?string $maxStorageLabel,
    ) {}
}
