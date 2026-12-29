<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Reminders;

use Spatie\LaravelData\Data;

/** A past-range button: 7, 30 or all days. */
final class ReminderRangeOptionData extends Data
{
    public function __construct(
        public string $value,
        public bool $active,
    ) {}
}
