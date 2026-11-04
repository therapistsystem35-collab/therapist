<?php

declare(strict_types=1);

namespace App\Domains\Appointments\DTO;

/**
 * Where a /map or /contact button lands: a redirect, a small page with the clinic details, or
 * the neutral not found page (unknown and expired look the same).
 */
final readonly class AppointmentLinkTarget
{
    public function __construct(
        public bool $found,
        public ?string $redirectUrl = null,
        public ?string $locationName = null,
        public ?string $address = null,
        public ?string $phoneDisplay = null,
        public ?string $phoneE164 = null,
        public ?int $appointmentId = null,
    ) {}

    public static function notFound(): self
    {
        return new self(false);
    }

    /** The same target, tagged with the appointment whose code was opened (for the click log). */
    public function forAppointment(int $appointmentId): self
    {
        return new self($this->found, $this->redirectUrl, $this->locationName, $this->address, $this->phoneDisplay, $this->phoneE164, $appointmentId);
    }
}
