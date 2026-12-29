<?php

declare(strict_types=1);

namespace App\Domains\Booking\Presentation\Screens;

use App\Domains\Booking\DTO\BookingDetailsResult;
use App\Domains\Booking\DTO\BookingFlowContext;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Presentation\BookingHeaderData;
use App\Domains\Booking\Presentation\BookingScreenParts;
use App\Domains\Booking\Services\BookingOpenState;
use App\Domains\Booking\Services\BookingPublicPageService;
use App\Domains\Booking\Support\BookingPhoneFormatter;

/**
 * Step 4: the phone and file number of a returning patient, or the name and phone of a new one.
 */
final class DetailsScreen
{
    public function __construct(
        private readonly BookingPublicPageService $pages,
        private readonly BookingOpenState $openState,
        private readonly BookingHeaderData $headers,
        private readonly BookingScreenParts $parts,
    ) {}

    /**
     * @param  string|null  $outcome  the BookingDetailsResult status of the last submit, if it came back here
     * @param  bool  $ipLocked  the file match lock is on for this IP
     * @return array<string, mixed>
     */
    public function present(BookingFlowContext $flow, ?string $outcome, bool $ipLocked): array
    {
        $returning = $flow->state->patientType() === BookingPatientType::Returning;
        $clinicPhone = $this->pages->clinicPhoneInternational($flow->therapist, $flow->location);

        return [
            'slug' => $flow->slug,
            'progress' => $this->parts->progress($flow, 'details'),
            'therapist' => BookingScreenParts::displayTherapist($flow->therapist),
            'headerMode' => 'chosen',
            'headerLocation' => BookingScreenParts::place($flow->location),
            'slot' => $this->parts->chosenSlot($flow),
            'returning' => $returning,
            'newPaused' => $returning && $this->openState->newPatientsPaused($flow->therapistId),
            'countries' => $this->pages->phoneCountries(),
            'phoneNational' => BookingPhoneFormatter::national((string) $flow->state->phone()?->e164),
            'fullName' => $flow->state->fullName(),
            'bookingFor' => $flow->state->bookingFor()->value,
            'bookerName' => $flow->state->bookerName(),
            // The neutral answer and the lock (spec 7.2 step 4 items 4 and 5). A locked IP shows it at once.
            'noMatch' => $outcome === BookingDetailsResult::NO_MATCH,
            'locked' => $returning && ($outcome === BookingDetailsResult::LOCKED || $ipLocked),
            'otp' => (bool) config('booking.otp_enabled'),
            'clinicPhone' => $clinicPhone,
            ...BookingScreenParts::closing($flow->therapist, $this->headers->chosen($flow->therapist, $flow->location), $clinicPhone),
        ];
    }
}
