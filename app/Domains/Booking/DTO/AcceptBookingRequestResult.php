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

    /** The chosen file is deleted or no longer reachable from the phone (edge 35). Reject or create new. */
    public const string PATIENT_UNRESOLVABLE = 'patient_unresolvable';

    /** The phone has an owner and the therapist has not chosen link or dependent yet. */
    public const string CHOICE_REQUIRED = 'choice_required';

    /** Plan patient limit reached (edge 36). Nothing was created. */
    public const string PLAN_LIMIT = 'plan_limit';

    /** The therapist's input is not usable (missing relationship or name). */
    public const string INVALID_INPUT = 'invalid_input';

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
