<?php

declare(strict_types=1);

namespace App\Domains\Booking\DTO;

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Models\BookingRequest;

/**
 * Outcome of a therapist accept. `message` is plain text for the therapist.
 */
final readonly class AcceptBookingRequestResult
{
    public const string ACCEPTED = 'accepted';

    /** Not pending any more: accepted, rejected or expired in another tab. */
    public const string ALREADY_HANDLED = 'already_handled';

    /** The request ran out (response window or slot start). Nothing to accept. */
    public const string EXPIRED = 'expired';

    /** The slot fails the availability check now. Reject is still possible. */
    public const string SLOT_FULL = 'slot_full';

    /** The file can no longer be booked or restored (gone, or the person has a live file again). Reject or create new. */
    public const string PATIENT_UNRESOLVABLE = 'patient_unresolvable';

    /**
     * The request needs a choice the therapist has not made, or the one sent is not offered any more
     * (BookingPatientResolver::options() under the lock). Nothing was created.
     */
    public const string CHOICE_REQUIRED = 'choice_required';

    /** Plan patient limit reached (edge 36). Nothing was created. */
    public const string PLAN_LIMIT = 'plan_limit';

    /** The therapist's input is not usable (missing relationship or name). */
    public const string INVALID_INPUT = 'invalid_input';

    /** The admin blocked the number: the request can only be rejected. */
    public const string BLOCKED = 'blocked';

    /** The patient already has an appointment that overlaps this time. */
    public const string PATIENT_BUSY = 'patient_busy';

    /** The time asked for was taken while a proposal was open: only reject or propose another time. */
    public const string ORIGINAL_SLOT_LOST = 'original_slot_lost';

    public function __construct(
        public string $status,
        public string $message = '',
        public ?BookingRequest $request = null,
        public ?AppointmentSchedule $appointment = null,
    ) {}

    public function accepted(): bool
    {
        return $this->status === self::ACCEPTED;
    }
}
