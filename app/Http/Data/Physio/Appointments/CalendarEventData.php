<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Appointments;

use App\Core\Support\EncryptedId;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Optional;

/** One FullCalendar event: an appointment, or an online request (pending or held). Wall times, no zone. */
final class CalendarEventData extends Data
{
    public function __construct(
        public string $title,
        public string $start,
        public string $end,
        public bool $editable,
        public bool $startEditable,
        public bool $durationEditable,
        /** FullCalendar 7: space-separated */
        public string $className,
        public CalendarEventPropsData $extendedProps,
    ) {}

    /**
     * @param  array<string, mixed>  $event  AppointmentCalendarFeed::events()
     */
    public static function forEvent(array $event): self
    {
        /** @var array<string, mixed> $props */
        $props = is_array($event['extendedProps'] ?? null) ? $event['extendedProps'] : [];

        return new self(
            title: (string) $event['title'],
            start: (string) $event['start'],
            end: (string) $event['end'],
            editable: (bool) $event['editable'],
            startEditable: (bool) $event['startEditable'],
            durationEditable: (bool) $event['durationEditable'],
            className: (string) $event['className'],
            extendedProps: new CalendarEventPropsData(
                status: (string) $props['status'],
                durationMinutes: (int) $props['duration_minutes'],
                type: $props['type'] ?? new Optional,
                locationType: $props['location_type'] ?? new Optional,
                appointmentId: isset($props['appointment_id']) ? EncryptedId::encode((int) $props['appointment_id']) : new Optional,
                isGuest: $props['is_guest'] ?? new Optional,
                onlineBooked: $props['online_booked'] ?? new Optional,
                blockedNumber: $props['blocked_number'] ?? new Optional,
                continuesNextDay: $props['continues_next_day'] ?? new Optional,
                detail: is_array($props['detail'] ?? null) ? CalendarAppointmentDetailData::forPayload($props['detail']) : new Optional,
                pendingRequest: $props['pending_request'] ?? new Optional,
                held: $props['held'] ?? new Optional,
                requestId: isset($props['request_id']) ? EncryptedId::encode((int) $props['request_id']) : new Optional,
                requestKey: $props['request_key'] ?? new Optional,
            ),
        );
    }
}
