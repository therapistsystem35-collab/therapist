<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Billing;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** How Whish Pay is set up. */
#[MapOutputName(SnakeCaseMapper::class)]
final class WhishConfigData extends Data
{
    public function __construct(
        public bool $enabled,
        public bool $configured,
        public string $baseUrl,
        public string $websiteUrl,
        public string $publicBaseUrl,
        public string $currency,
        public string $successCallbackExample,
    ) {}
}
