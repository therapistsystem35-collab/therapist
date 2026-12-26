<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Appointments;

use Spatie\LaravelData\Data;

/** One hit of the calendar's patient search. A guest has no id and no phone. */
final class CalendarSearchHitData extends Data
{
    public function __construct(
        public string $key,
        public CalendarSearchKind $kind,
        public string $id,
        public string $name,
        public ?string $phone,
    ) {}
}
