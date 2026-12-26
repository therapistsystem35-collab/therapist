<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Appointments;

use Spatie\LaravelData\Data;

/** One choice of the accept dialog. `value` is what the sheet sends back; the accept checks it again. */
final class BookingAcceptChoiceData extends Data
{
    public function __construct(
        public string $value,
        public string $label,
        public string $hint,
        public bool $needsName,
        public bool $needsRelationship,
        public bool $needsGuardianName,
    ) {}
}
