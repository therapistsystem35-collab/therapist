<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Templates;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The template card's edit form. */
#[MapOutputName(SnakeCaseMapper::class)]
final class AdminTemplateEditData extends Data
{
    public function __construct(
        /** admin or therapist */
        public string $ownerType,
        public string $therapistId,
        public string $name,
        public string $desc,
        public string $type,
        public bool $appliesToCase,
        public bool $appliesToSession,
    ) {}
}
