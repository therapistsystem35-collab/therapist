<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Portal;

use Spatie\LaravelData\Data;

/** A notice a therapist left for the patient. */
final class HomeNoticeData extends Data
{
    public function __construct(
        public string $personKey,
        public string $patientId,
        public string $title,
        public string $message,
    ) {}
}
