<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Appointments;

use App\Core\Support\EncryptedId;
use App\Domains\Appointments\DTO\TherapistAppointmentStatsData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One visible range of the physio calendar (FullCalendar events), the header stats and the booking
 * modal pickers. Event ids go out encrypted; internal ids and URLs of the detail payload are dropped.
 */
final class CalendarFeedResource extends JsonResource
{
    /**
     * Keep array keys: the duration presets are keyed by minutes (30, 45, ...), and Laravel's resource filter
     * would otherwise turn an all-numeric map into a list (the picker then read "0 min", "1 min", ...).
     */
    public bool $preserveKeys = true;

    /**
     * @param  list<array<string, mixed>>  $events  AppointmentCalendarFeed::events()
     */
    public function __construct(
        array $events,
        private readonly string $now,
        private readonly TherapistAppointmentStatsData $stats,
        private readonly bool $bookingEnabled,
        private readonly BookingFormOptionsResource $options,
    ) {
        parent::__construct($events);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var list<array<string, mixed>> $events */
        $events = $this->resource;

        return [
            'events' => array_map(self::event(...), $events),
            'labels' => [
                'onlineBooked' => __('booking.physio_calendar.online_badge'),
                'requestStatus' => __('booking.physio_calendar.request_status'),
                'requestHeld' => __('booking.physio_calendar.request_held'),
                'requestOpen' => __('booking.physio_calendar.request_open'),
            ],
            'now' => $this->now,
            'stats' => [
                'today' => $this->stats->todayCount,
                'remaining_week' => $this->stats->remainingWeekCount,
                'missed_week' => $this->stats->missedWeekCount,
            ],
            'booking_enabled' => $this->bookingEnabled,
            ...$this->options->resolve($request),
        ];
    }

    /**
     * @param  array<string, mixed>  $event
     * @return array<string, mixed>
     */
    private static function event(array $event): array
    {
        $props = is_array($event['extendedProps'] ?? null) ? $event['extendedProps'] : [];
        if (isset($props['appointment_id'])) {
            $props['appointment_id'] = EncryptedId::encode((int) $props['appointment_id']);
        }
        if (isset($props['request_id'])) {
            $props['request_id'] = EncryptedId::encode((int) $props['request_id']);
        }
        unset($props['injury_id']);
        if (is_array($props['detail'] ?? null)) {
            $detail = $props['detail'];
            $detail['id'] = $detail['editId'] ?? null;
            $detail['patientKey'] = (($detail['patientId'] ?? 0) > 0 && ! ($detail['isGuest'] ?? false))
                ? EncryptedId::encode((int) $detail['patientId'])
                : null;
            // therapistLocationId stays: the Edit form preselects the clinic with it (the same ids as the booking form's options).
            unset($detail['editId'], $detail['patientId'], $detail['injuryId'], $detail['patientUrl']);
            $props['detail'] = $detail;
        }
        $event['extendedProps'] = $props;

        return $event;
    }
}
