<?php

declare(strict_types=1);

namespace App\Domains\Appointments\DTO;

final readonly class ResolvedAppointmentPatientSelection
{
    public function __construct(
        public ?int $patientId,
        public ?string $guestPatientName,
        public bool $autoLinkedFromTypedName,
        public bool $patientNotFound = false,
    ) {}

    public static function notFound(): self
    {
        return new self(
            patientId: null,
            guestPatientName: null,
            autoLinkedFromTypedName: false,
            patientNotFound: true,
        );
    }
}
