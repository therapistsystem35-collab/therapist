<?php

declare(strict_types=1);

namespace App\Domains\Booking\Presentation\Screens;

use App\Domains\Booking\DTO\BookingFlowContext;
use App\Domains\Booking\Enums\BookingForWhom;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Presentation\BookingHeaderData;
use App\Domains\Booking\Presentation\BookingScreenParts;
use App\Domains\Booking\Services\BookingPublicPageService;
use App\Domains\Booking\Services\ReturningPatientMatcher;
use App\Domains\Booking\Support\BookingPatientDate;
use App\Domains\Booking\Support\BookingTherapistName;
use App\Domains\Booking\Support\BookingZoneLabel;
use Carbon\CarbonImmutable;

/**
 * Step 6: the summary of the booking before it is sent, with a "Change" link per row.
 */
final class ReviewScreen
{
    public function __construct(
        private readonly BookingPublicPageService $pages,
        private readonly ReturningPatientMatcher $matcher,
        private readonly BookingHeaderData $headers,
        private readonly BookingScreenParts $parts,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function present(BookingFlowContext $flow): array
    {
        $state = $flow->state;
        $location = $flow->location;
        $type = $state->patientType() ?? BookingPatientType::New;
        $time = (string) $state->time();

        return [
            'slug' => $flow->slug,
            'progress' => $this->parts->progress($flow, 'review'),
            'therapist' => BookingScreenParts::displayTherapist($flow->therapist),
            'headerMode' => 'chosen',
            'headerLocation' => BookingScreenParts::place($location),
            'summary' => [
                'therapist' => BookingTherapistName::for($flow->therapist),
                'date' => BookingScreenParts::day(CarbonImmutable::parse((string) $state->date())),
                'time' => $time,
                'duration' => $type === BookingPatientType::Returning ? (int) $flow->settings->returning_duration_min : (int) $flow->settings->new_duration_min,
                'zone' => BookingZoneLabel::for($flow->zone),
                'location' => BookingScreenParts::place($location),
                'directions' => $location !== null ? $this->pages->directionsUrl($location) : null,
                // A returning patient only ever sees the file's name masked (spec 7.2 step 4 item 3).
                'patient' => $state->patientId() !== null ? $this->matcher->maskedName((int) $state->patientId()) : $state->fullName(),
                'type' => $type->value,
                'bookingFor' => $type === BookingPatientType::New && $state->bookingFor() !== BookingForWhom::Me ? $state->bookingFor()->label() : null,
                'bookerName' => $type === BookingPatientType::New ? $state->bookerName() : null,
                ...($time !== '' ? ['timeLabel' => BookingPatientDate::time($time)] : []),
            ],
            // "Change" next to a row goes back to the step that owns it; picking again comes back here.
            'changeLinks' => [
                'when' => route('booking.public.time', ['slug' => $flow->slug, 'date' => $state->date()], false),
                'where' => $this->pages->offeredCount($flow->therapistId) > 1 ? route('booking.public.location', ['slug' => $flow->slug], false) : null,
                'patient' => route('booking.public.details', ['slug' => $flow->slug], false),
            ],
            'cutoffHours' => (int) $flow->settings->cancel_cutoff_hours,
            'idempotencyKey' => $state->idempotencyKey(),
            ...BookingScreenParts::closing($flow->therapist, $this->headers->chosen($flow->therapist, $location)),
        ];
    }
}
