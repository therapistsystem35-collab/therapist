<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Support;

final readonly class AppointmentTypedPatientNameResolution
{
    private function __construct(
        public bool $isGuest,
        public bool $isAmbiguous,
        public ?int $patientId,
    ) {}

    public static function guest(): self
    {
        return new self(isGuest: true, isAmbiguous: false, patientId: null);
    }

    public static function linked(int $patientId): self
    {
        return new self(isGuest: false, isAmbiguous: false, patientId: $patientId);
    }

    public static function ambiguous(): self
    {
        return new self(isGuest: false, isAmbiguous: true, patientId: null);
    }
}
