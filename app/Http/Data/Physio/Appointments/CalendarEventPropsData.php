<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Appointments;

use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;
use Spatie\LaravelData\Optional;

/**
 * The extendedProps of a calendar event. An appointment carries its type, location and detail; an online
 * request carries `pending_request`, `held` and its ids. Keys an event does not have are left out.
 */
#[MapOutputName(SnakeCaseMapper::class)]
final class CalendarEventPropsData extends Data
{
    public function __construct(
        public string $status,
        public int $durationMinutes,
        public string|Optional $type = new Optional,
        public string|Optional $locationType = new Optional,
        public string|Optional $appointmentId = new Optional,
        public bool|Optional $isGuest = new Optional,
        public bool|Optional $onlineBooked = new Optional,
        public bool|Optional $blockedNumber = new Optional,
        public bool|Optional $continuesNextDay = new Optional,
        public CalendarAppointmentDetailData|Optional $detail = new Optional,
        public bool|Optional $pendingRequest = new Optional,
        /** A proposed time, held until the patient answers. */
        public bool|Optional $held = new Optional,
        public string|Optional $requestId = new Optional,
        /** Equals the `key` of the request's card; `request_id` is encrypted anew in every answer. */
        public string|Optional $requestKey = new Optional,
    ) {}
}
