<?php

declare(strict_types=1);

namespace App\Http\Data\Patient\Booking;

use Spatie\LaravelData\Attributes\Validation\DateFormat;
use Spatie\LaravelData\Attributes\Validation\Uuid;
use Spatie\LaravelData\Data;

/** Body of POST /api/patient/booking. The ids are encrypted; patientId is null for the viewer's own file. */
final class StoreBookingData extends Data
{
    public function __construct(
        public string $therapistId,
        public string $locationId,
        public ?string $patientId,
        #[DateFormat('Y-m-d')]
        public string $date,
        #[DateFormat('H:i')]
        public string $time,
        public bool $consent,
        #[Uuid]
        public string $idempotencyKey,
    ) {}
}
