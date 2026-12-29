<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Reminders;

use Spatie\LaravelData\Attributes\MapName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** GET /api/physio/reminders on a plan without reminders: the plan that would unlock them. */
#[MapName(SnakeCaseMapper::class)]
final class RemindersLockedData extends Data
{
    public function __construct(
        /** @var true */
        public bool $locked,
        public ?string $upgradePlan,
    ) {}
}
