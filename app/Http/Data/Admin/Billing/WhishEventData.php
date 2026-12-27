<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Billing;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** An entry of an intent's event log, newest first. */
#[MapOutputName(SnakeCaseMapper::class)]
final class WhishEventData extends Data
{
    public function __construct(
        public string $at,
        public string $type,
        public string $payloadJson,
    ) {}
}
