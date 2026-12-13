<?php

declare(strict_types=1);

namespace App\Domains\Booking\DTO;

use App\Domains\Booking\Enums\BookingAcceptResolution;

final readonly class AcceptBookingRequestData
{
    public function __construct(
        public int $requestId,
        public BookingAcceptResolution $resolution = BookingAcceptResolution::Auto,
        /** Guardian relationship for CreateDependent, one of BookingPatientResolver::RELATIONSHIPS. */
        public ?string $relationship = null,
        /** The name of a person this accept creates (CreateDependent, CreateNew of a new person). The request's name when empty. */
        public ?string $fullName = null,
        /** Only for BookFile: which of the files the phone reaches. */
        public ?int $patientId = null,
        /** Optional short note on the relationship, for example "aunt" with Other. */
        public ?string $relationshipNote = null,
        /** CreateDependent on a phone with no account yet: the guardian's name, else the booker's name. */
        public ?string $guardianName = null,
    ) {}
}
