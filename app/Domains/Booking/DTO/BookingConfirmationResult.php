<?php

declare(strict_types=1);

namespace App\Domains\Booking\DTO;

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Models\BookingRequest;

final readonly class BookingConfirmationResult
{
    public const string CONFIRMED = 'confirmed';

    /** The slot failed the availability re-check under the lock ("This time is now full"). */
    public const string SLOT_FULL = 'slot_full';

    /** The chosen patient is not reachable from the phone any more (soft deleted, link revoked). */
    public const string PATIENT_UNRESOLVABLE = 'patient_unresolvable';

    public function __construct(
        public string $status,
        public ?BookingRequest $request = null,
        public ?AppointmentSchedule $appointment = null,
    ) {}

    public function confirmed(): bool
    {
        return $this->status === self::CONFIRMED;
    }
}
