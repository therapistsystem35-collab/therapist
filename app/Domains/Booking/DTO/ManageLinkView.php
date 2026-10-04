<?php

declare(strict_types=1);

namespace App\Domains\Booking\DTO;

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;

/**
 * What the private manage page shows (spec 13). Built by BookingManageLinkService. No
 * identity beyond the booking itself, never another patient's data (spec 13.7).
 */
final readonly class ManageLinkView
{
    /** The link is not valid any more (unknown token, or 7 days after a final non accepted status). */
    public const string GONE = 'gone';

    /** Waiting for the therapist. */
    public const string PENDING = 'pending';

    /** An appointment exists and has not ended. */
    public const string CONFIRMED = 'confirmed';

    /** The appointment ended (edge 24). */
    public const string PASSED = 'passed';

    public const string REJECTED = 'rejected';

    public const string EXPIRED = 'expired';

    public const string CANCELLED_BY_PATIENT = 'cancelled_by_patient';

    /** The appointment was cancelled, by the therapist or by the patient. */
    public const string APPOINTMENT_CANCELLED = 'appointment_cancelled';

    /** Closed by the system because the clinic stopped taking online bookings (edge 10). */
    public const string VOIDED = 'voided';

    /** An accepted request whose appointment no longer exists (edge 39). */
    public const string CLOSED = 'closed';

    public function __construct(
        public string $state,
        public ?BookingRequest $request = null,
        public ?AppointmentSchedule $appointment = null,
        public ?User $therapist = null,
        public ?TherapistLocation $location = null,
        /** "Cancel request" is offered. */
        public bool $canCancelRequest = false,
        /** "Cancel appointment" is offered. */
        public bool $canCancelAppointment = false,
        /** Accepted, not ended, but inside the cancel cutoff: "Please contact the clinic". */
        public bool $insideCutoff = false,
        public int $cutoffHours = 0,
    ) {}
}
