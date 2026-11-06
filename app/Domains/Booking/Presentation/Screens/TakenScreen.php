<?php

declare(strict_types=1);

namespace App\Domains\Booking\Presentation\Screens;

use App\Domains\Booking\DTO\BookingFlowContext;
use App\Domains\Booking\DTO\SlotData;
use App\Domains\Booking\Presentation\BookingHeaderData;
use App\Domains\Booking\Presentation\BookingScreenParts;
use App\Domains\Booking\Services\BookingPublicPageService;
use App\Domains\Booking\Support\BookingPatientDate;
use App\Domains\Booking\Support\BookingZoneLabel;
use App\Domains\Therapists\Models\TherapistLocation;
use Carbon\CarbonImmutable;

/**
 * "This time was just taken" with the nearest free times as buttons, each day under its heading.
 */
final class TakenScreen
{
    public function __construct(
        private readonly BookingPublicPageService $pages,
        private readonly BookingHeaderData $headers,
    ) {}

    /**
     * @param  list<SlotData|array{date: string, startTime: string}>  $slots  fresh from the submit, or as
     *                                                                        kept for the language switch
     * @return array<string, mixed>
     */
    public function present(BookingFlowContext $flow, ?TherapistLocation $location, array $slots, int $duration): array
    {
        $clinicPhone = $this->pages->clinicPhoneInternational($flow->therapist, $location);
        $slots = array_map(fn (SlotData|array $slot): array => $slot instanceof SlotData
            ? BookingScreenParts::slot($slot)
            : ['date' => $slot['date'], 'start_time' => $slot['startTime'], 'label' => BookingPatientDate::time($slot['startTime'])], $slots);
        $days = [];

        foreach ($slots as $slot) {
            $days[$slot['date']] ??= BookingPatientDate::day(CarbonImmutable::parse($slot['date']));
        }

        return [
            'slug' => $flow->slug,
            'therapist' => BookingScreenParts::displayTherapist($flow->therapist),
            'slots' => $slots,
            'duration' => $duration,
            'zoneLabel' => BookingZoneLabel::for($flow->zone),
            'clinicPhone' => $clinicPhone,
            'switchUrl' => route('booking.public.screen', ['slug' => $flow->slug], false),
            ...BookingScreenParts::closing($flow->therapist, $this->headers->auto($flow->therapist), $clinicPhone),
            ...($days !== [] ? ['slotDays' => $days] : []),
        ];
    }
}
