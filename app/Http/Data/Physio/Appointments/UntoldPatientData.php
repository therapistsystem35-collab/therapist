<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Appointments;

use Spatie\LaravelData\Data;

/** A patient not yet told that the clinic cancelled or changed their online booking. */
final class UntoldPatientData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        /** cancelled or changed */
        public string $kind,
        public string $dateLabel,
        public string $timeLabel,
        public string $locationName,
        public ?string $whatsAppUrl,
    ) {}
}
