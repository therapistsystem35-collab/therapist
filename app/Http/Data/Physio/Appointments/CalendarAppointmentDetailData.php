<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Appointments;

use App\Core\Support\EncryptedId;
use Spatie\LaravelData\Data;

/**
 * The detail modal of a calendar appointment: AppointmentDetailPayload without the internal ids. `id` is the
 * encrypted appointment id; `patientKey` the patient's, null for a walk-in. Never a booking code.
 */
final class CalendarAppointmentDetailData extends Data
{
    public function __construct(
        public string $id,
        public string $patientName,
        public bool $isGuest,
        /** Y-m-d */
        public string $date,
        public string $dateLabel,
        public string $timeHour,
        public string $timeMinute,
        /** AM or PM */
        public string $timePeriod,
        public string $timeLabel,
        public string $timezoneAbbreviation,
        public string $timezoneLabel,
        public string $timezoneIana,
        public string $timezoneFriendlyName,
        public ?string $timezoneMismatchNote,
        public int $durationMinutes,
        public string $type,
        public string $typeLabel,
        public string $typeClass,
        public string $locationType,
        /** The clinic location's id (as in the booking form's location options); '' for a private visit. */
        public string $therapistLocationId,
        public string $locationLabel,
        public bool $isPrivateLocation,
        public bool $isOnlineBooked,
        public ?string $onlineBookedAt,
        public ?OnlinePatientType $onlinePatientType,
        public string $statusValue,
        public string $displayStatusValue,
        public string $statusLabel,
        public bool $canRevertToScheduled,
        /** The start time has passed: Completed and Missed can be chosen. */
        public bool $hasStarted,
        public bool $remindersEnabled,
        public ?string $phone,
        public ?string $phoneDisplay,
        public string $notes,
        public ?string $patientKey,
    ) {}

    /**
     * @param  array<string, mixed>  $payload  AppointmentDetailPayload::fromModel()
     */
    public static function forPayload(array $payload): self
    {
        $patientKey = (($payload['patientId'] ?? 0) > 0 && ! ($payload['isGuest'] ?? false))
            ? EncryptedId::encode((int) $payload['patientId'])
            : null;

        return self::from(['id' => $payload['editId'] ?? null, 'patientKey' => $patientKey] + $payload);
    }
}
