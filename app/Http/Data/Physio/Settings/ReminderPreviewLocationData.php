<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Settings;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A location as the reminder message prints it ("Not set" when empty). */
#[MapOutputName(SnakeCaseMapper::class)]
final class ReminderPreviewLocationData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public string $locationLine,
        public string $phoneLine,
    ) {}
}
