<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Reminders;

use Spatie\LaravelData\Data;

/** One step of the four-step tracker (Scheduled, Sent, Delivered, Read). `time` only on a reached step. */
final class ReminderStepData extends Data
{
    public function __construct(
        public string $key,
        public string $label,
        public bool $reached,
        public ?string $time,
        public bool $problem,
        public bool $waiting,
    ) {}
}
