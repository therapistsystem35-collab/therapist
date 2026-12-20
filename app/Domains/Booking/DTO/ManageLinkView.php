<?php

declare(strict_types=1);

namespace App\Domains\Booking\DTO;

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Therapists\Models\TherapistLocation;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;

/**
 * What the private manage page shows (spec 13). Built by BookingManageLinkService. No
 * identity beyond the booking itself, never another patient's data (spec 13.7).
 *
 * Once the request became an appointment, the appointment is the truth: `date`, `time`, `durationMin`,
 * `zone` and `location` are the appointment's, so a reschedule or a new location shows here. Before
 * that they are the request's.
 */
final readonly class ManageLinkView
{
    /** The link is not valid any more (unknown token, or its days after the booking closed are over). */
    public const string GONE = 'gone';

    /** Waiting for the therapist. */
    public const string PENDING = 'pending';

    /** An appointment exists and has not ended. */
    public const string CONFIRMED = 'confirmed';

    /** The appointment ended (edge 24) without being marked completed: its time is over, or it was missed. */
    public const string PASSED = 'passed';

    /** The clinic marked the appointment completed: the visit took place. */
    public const string COMPLETED = 'completed';

    /** The clinic offered another time: the patient confirms or declines it. */
    public const string TIME_PROPOSED = 'time_proposed';

    /** The patient declined the proposed time. */
    public const string DECLINED = 'declined';

    public const string REJECTED = 'rejected';

    public const string EXPIRED = 'expired';

    public const string CANCELLED_BY_PATIENT = 'cancelled_by_patient';

    /** The patient cancelled the appointment. */
    public const string APPOINTMENT_CANCELLED = 'appointment_cancelled';

    /** The clinic cancelled the appointment (its last cancel was not the patient's). No actions. */
    public const string CLINIC_CANCELLED = 'clinic_cancelled';

    /**
     * The clinic moved the appointment to another patient, who is not reached through this phone. View
     * only, without the appointment's details: it is someone else's now (spec 13.7). "Please contact the clinic".
     */
    public const string REASSIGNED = 'reassigned';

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
        /** The wall date, start time (H:i) and length of the booking. Null and 0 when the page must not show them. */
        public ?CarbonImmutable $date = null,
        public ?string $time = null,
        public int $durationMin = 0,
        /** The zone the times are labelled in. */
        public string $zone = 'UTC',
        /** The time asked for, while another one is proposed. */
        public ?CarbonImmutable $previousDate = null,
        public ?string $previousTime = null,
        /** Still waiting for the clinic after it took a proposal back. */
        public bool $proposalWithdrawn = false,
        /** The proposal the page shows (proposal messages sent so far). The answer carries it back; another number means withdrawn. */
        public int $proposalVersion = 0,
    ) {}
}
