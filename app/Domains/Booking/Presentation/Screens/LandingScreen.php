<?php

declare(strict_types=1);

namespace App\Domains\Booking\Presentation\Screens;

use App\Domains\Booking\DTO\BookingFlowContext;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Presentation\BookingHeaderData;
use App\Domains\Booking\Presentation\BookingScreenParts;
use App\Domains\Booking\Services\BookingOpenState;
use App\Domains\Booking\Services\BookingPublicPageService;
use App\Domains\Booking\Support\BookingNextAvailable;
use App\Domains\Therapists\Models\TherapistLocation;
use Carbon\CarbonImmutable;

/**
 * Step 1: the patient type choice, each with its own first free time.
 */
final class LandingScreen
{
    public function __construct(
        private readonly BookingPublicPageService $pages,
        private readonly BookingOpenState $openState,
        private readonly BookingHeaderData $headers,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function present(BookingFlowContext $flow): array
    {
        // The patient type is not known yet: each choice shows its own first free time at its own session
        // length, and the line above them the earliest of the two. While the link is paused the new patient
        // choice says so up front, a fact about the link and never about a phone (spec 15.2, edge 33).
        $newPaused = $this->openState->newPatientsPaused($flow->therapistId);
        $landing = $this->pages->landingNextAvailable($flow->therapistId, $newPaused ? [BookingPatientType::New] : []);
        $today = CarbonImmutable::now($flow->zone)->toDateString();
        $clinicPhone = $this->pages->clinicPhoneInternational($flow->therapist);

        return [
            'slug' => $flow->slug,
            'therapist' => BookingScreenParts::displayTherapist($flow->therapist),
            'locationCount' => $landing['locations'],
            'nextAvailable' => $landing['soonest'] !== null ? $this->nextAvailableText($landing['soonest'], $today, $landing['locations'] > 1) : null,
            'typeNext' => array_map(
                fn (?array $next): ?string => $next !== null ? BookingNextAvailable::when($next['date'], $next['time'], $today) : null,
                $landing['byType'],
            ),
            'newPaused' => $newPaused,
            'clinicPhone' => $clinicPhone,
            'chosen' => $flow->state->patientType()?->value,
            ...BookingScreenParts::closing($flow->therapist, $this->headers->auto($flow->therapist), $clinicPhone),
        ];
    }

    /**
     * "Next available: Today, 1:30 PM", in the practice's own zone. With more than one location it
     * also names where.
     *
     * @param  array{date: string, time: string, location: TherapistLocation}  $next
     */
    private function nextAvailableText(array $next, string $today, bool $nameLocation): string
    {
        $when = BookingNextAvailable::when($next['date'], $next['time'], $today);

        return $nameLocation
            ? __('booking.landing.next_available_at', ['when' => $when, 'location' => $next['location']->name])
            : __('booking.landing.next_available', ['when' => $when]);
    }
}
