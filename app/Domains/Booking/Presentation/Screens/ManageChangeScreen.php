<?php

declare(strict_types=1);

namespace App\Domains\Booking\Presentation\Screens;

use App\Domains\Booking\DTO\ManageLinkView;
use App\Domains\Booking\DTO\SlotQueryData;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Interface\Services\IAvailabilityService;
use App\Domains\Booking\Presentation\BookingScreenParts;
use App\Domains\Booking\Services\BookingPublicPageService;
use App\Domains\Therapists\Models\TherapistLocation;
use Carbon\CarbonImmutable;

/**
 * Pick the new place, day and time of a booked appointment. The days and times are the ones a new
 * booking would be offered, without the appointment being moved standing in its own way.
 */
final class ManageChangeScreen
{
    public function __construct(
        private readonly IAvailabilityService $availability,
        private readonly BookingPublicPageService $pages,
        private readonly ManageScreen $manage,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function present(ManageLinkView $view, string $token, ?string $notice, ?int $locationId, ?string $date): array
    {
        $therapistId = (int) $view->request?->therapist_id;
        $appointmentId = (int) $view->appointment?->id;
        $locations = $this->pages->offeredLocationsList($therapistId);
        $ids = array_map(static fn (TherapistLocation $location): int => (int) $location->id, $locations);
        $current = (int) $view->appointment?->therapist_location_id;
        $selected = in_array($locationId, $ids, true) ? $locationId : (in_array($current, $ids, true) ? $current : ($ids[0] ?? null));

        $days = $selected !== null
            ? $this->availability->availableDates($therapistId, $selected, BookingPatientType::Returning, '1970-01-01', '9999-12-31', $appointmentId)
            : [];
        // Start on the day the visit is on now, so picking only a new time never moves it to another day.
        $booked = $view->appointment?->date?->toDateString();
        $day = in_array($date, $days, true) ? $date : (in_array($booked, $days, true) ? $booked : ($days[0] ?? null));
        $slots = $day !== null
            ? $this->availability->slotsForDate(new SlotQueryData($therapistId, (int) $selected, $day, BookingPatientType::Returning, excludeAppointmentId: $appointmentId))
            : [];

        return [
            ...$this->manage->present($view, $token, $notice),
            'locations' => array_map(static fn (TherapistLocation $location): ?array => BookingScreenParts::place($location), $locations),
            'locationId' => $selected,
            'days' => array_map(static fn (string $value): ?array => BookingScreenParts::day(CarbonImmutable::parse($value)), $days),
            'selectedDate' => $day,
            'slots' => array_map(BookingScreenParts::slot(...), $slots),
        ];
    }
}
