<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Subscription;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A checkout refused because a Whish payment is still open: where to finish it. */
#[MapOutputName(SnakeCaseMapper::class)]
final class PaymentInProgressData extends Data
{
    public function __construct(
        public string $collectUrl,
    ) {}
}
