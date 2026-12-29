<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Reminders;

use Spatie\LaravelData\Data;

/** A status filter button. `value` '' is All; `count` is null for Upcoming's All. */
final class ReminderFilterData extends Data
{
    public function __construct(
        public string $value,
        public ?int $count,
        public bool $active,
        /** danger, warning or null */
        public ?string $tone,
    ) {}
}
