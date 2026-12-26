<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Appointments;

use App\Domains\Appointments\DTO\TherapistAppointmentStatsData;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * GET /api/physio/calendar: the events of the range, the copy, the clock, this week's numbers and the
 * pickers of the booking modal (the same fields as BookingFormOptionsData, at the top level).
 */
#[MapOutputName(SnakeCaseMapper::class)]
final class CalendarFeedData extends Data
{
    /**
     * @param  list<CalendarEventData>  $events
     * @param  list<BookingLocationChoiceData>  $locations
     * @param  array<string, string>  $durations  minutes => label
     * @param  array<string, string>  $types  type value => label
     */
    public function __construct(
        #[DataCollectionOf(CalendarEventData::class)]
        public array $events,
        public CalendarFeedLabelsData $labels,
        /** The practice's wall clock, Y-m-d\TH:i:s */
        public string $now,
        public CalendarStatsData $stats,
        public bool $bookingEnabled,
        #[DataCollectionOf(BookingLocationChoiceData::class)]
        public array $locations,
        public string $defaultLocationId,
        public bool $requiresClinicLocation,
        public array $durations,
        public array $types,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $events  AppointmentCalendarFeed::events()
     */
    public static function forRange(array $events, string $now, TherapistAppointmentStatsData $stats, bool $bookingEnabled, BookingFormOptionsData $options): self
    {
        return new self(
            events: array_map(CalendarEventData::forEvent(...), $events),
            labels: new CalendarFeedLabelsData(
                onlineBooked: (string) __('booking.physio_calendar.online_badge'),
                requestStatus: (string) __('booking.physio_calendar.request_status'),
                requestHeld: (string) __('booking.physio_calendar.request_held'),
                requestOpen: (string) __('booking.physio_calendar.request_open'),
            ),
            now: $now,
            stats: new CalendarStatsData(
                today: $stats->todayCount,
                remainingWeek: $stats->remainingWeekCount,
                missedWeek: $stats->missedWeekCount,
            ),
            bookingEnabled: $bookingEnabled,
            locations: $options->locations,
            defaultLocationId: $options->defaultLocationId,
            requiresClinicLocation: $options->requiresClinicLocation,
            durations: $options->durations,
            types: $options->types,
        );
    }
}
