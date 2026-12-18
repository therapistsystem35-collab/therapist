<?php

declare(strict_types=1);

namespace App\Domains\Booking\Presentation\Screens;

use App\Core\Support\EncryptedId;
use App\Domains\Booking\DTO\BookingFlowContext;
use App\Domains\Booking\Presentation\BookingHeaderData;
use App\Domains\Booking\Presentation\BookingScreenParts;
use App\Domains\Booking\Services\BookingPhoneService;
use App\Domains\Booking\Services\BookingPublicPageService;
use App\Domains\Booking\Services\ReturningPatientMatcher;

/**
 * "Who is this booking for?" for a returning patient whose phone reaches more than one file at this
 * therapist (own file and dependents). First names only: the phone and code are already proven.
 */
final class PatientScreen
{
    public function __construct(
        private readonly BookingPublicPageService $pages,
        private readonly BookingHeaderData $headers,
        private readonly BookingScreenParts $parts,
        private readonly ReturningPatientMatcher $matcher,
        private readonly BookingPhoneService $phones,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function present(BookingFlowContext $flow): array
    {
        $clinicPhone = $this->pages->clinicPhoneInternational($flow->therapist, $flow->location);
        $comparable = $this->phones->parse((string) $flow->state->phone()?->e164)->comparable;

        // Read again from the phone: only files it reaches now are offered.
        $patients = array_map(
            static fn (array $file): array => ['id' => EncryptedId::encode($file['id']), 'firstName' => $file['firstName']],
            $this->matcher->reachableFirstNames($flow->therapistId, $comparable),
        );

        return [
            'slug' => $flow->slug,
            // Same step count as the details step: this screen is part of it.
            'progress' => [...$this->parts->progress($flow, 'details'), 'back' => route('booking.public.details', ['slug' => $flow->slug], false)],
            'therapist' => BookingScreenParts::displayTherapist($flow->therapist),
            'headerMode' => 'chosen',
            'headerLocation' => BookingScreenParts::place($flow->location),
            'slot' => $this->parts->chosenSlot($flow),
            'patients' => $patients,
            'clinicPhone' => $clinicPhone,
            ...BookingScreenParts::closing($flow->therapist, $this->headers->chosen($flow->therapist, $flow->location), $clinicPhone),
        ];
    }
}
