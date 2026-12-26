<?php

declare(strict_types=1);

namespace App\Domains\Booking\Presentation;

use App\Core\Spa\AppointmentDetailPayload;
use App\Domains\Appointments\DTO\TherapistCalendarRangeQueryData;
use App\Domains\Appointments\Enums\AppointmentSource;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Appointments\Services\AppointmentCalendarQueryService;
use App\Domains\Appointments\Services\AppointmentClock;
use App\Domains\Booking\Enums\BookingRequestStatus;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Booking\Repositories\BlockedPhoneRepository;
use App\Domains\Booking\Services\BookingRequestSheetService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;

/**
 * FullCalendar event feed for the Physio appointments page: the therapist's
 * appointments plus pending online booking requests. Lives in Booking because
 * Booking builds on Appointments, never the other way round.
 * Offset-less wall clocks: FullCalendar runs with timeZone UTC as a coercion.
 */
final class AppointmentCalendarFeed
{
    public const string WALL_FORMAT = 'Y-m-d\\TH:i:s';

    /** The longest range one feed request may cover, in days. */
    public const int MAX_RANGE_DAYS = 62;

    public function __construct(
        private readonly AppointmentCalendarQueryService $calendar,
        private readonly BookingRequestSheetService $requests,
        private readonly AppointmentClock $clock,
        private readonly BlockedPhoneRepository $blockedPhones,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function events(
        int $therapistId,
        string $rangeStart,
        string $rangeEnd,
        string $statusFilter = 'all',
        string $locationFilter = 'all',
        string $sourceFilter = 'all',
        ?int $patientId = null,
        ?string $guestName = null,
    ): array {
        $start = Carbon::parse($rangeStart)->format('Y-m-d');
        $endInclusive = Carbon::parse($rangeEnd)->subSecond()->format('Y-m-d');
        // The widest view (month, six weeks) asks for 42 days. A hand-made range of decades would load the whole history.
        $furthest = Carbon::parse($start)->addDays(self::MAX_RANGE_DAYS - 1)->format('Y-m-d');
        $endInclusive = min($endInclusive, $furthest);

        if (Carbon::parse($start)->gt(Carbon::parse($endInclusive))) {
            return [];
        }

        $practiceTimezone = $this->clock->practiceZone($therapistId);
        $found = $this->calendar
            ->forRange(new TherapistCalendarRangeQueryData(
                therapistId: $therapistId,
                start: $start,
                end: $endInclusive,
                status: $statusFilter !== 'all' ? $statusFilter : null,
                patientId: $patientId,
                locationType: $locationFilter !== 'all' ? $locationFilter : null,
                guestName: $guestName,
                source: $sourceFilter === 'online' ? AppointmentSource::OnlineBooking->value : null,
            ));
        $blocked = array_flip($this->blockedPhones->blockedAppointmentIds($therapistId, $found->pluck('id')->all()));
        $onlineRequestDetails = BookingRequest::query()
            ->whereIn('appointment_schedule_id', $found->where('source', AppointmentSource::OnlineBooking)->pluck('id'))
            ->whereNotNull('appointment_schedule_id')
            ->orderByDesc('created_at')
            ->get(['appointment_schedule_id', 'created_at', 'patient_type'])
            ->unique('appointment_schedule_id')
            ->keyBy('appointment_schedule_id');
        $appointments = $found
            ->map(fn (AppointmentSchedule $appt): array => $this->event(
                $appt,
                $practiceTimezone,
                isset($blocked[$appt->id]),
                $onlineRequestDetails->get($appt->id),
            ))
            ->values()
            ->all();

        return [
            ...$appointments,
            ...$this->pending($therapistId, $start, $endInclusive, $statusFilter, $locationFilter, $patientId, $guestName),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function pending(
        int $therapistId,
        string $start,
        string $endInclusive,
        string $statusFilter,
        string $locationFilter,
        ?int $patientId,
        ?string $guestName,
    ): array {
        if (! (bool) config('booking.enabled')
            || $statusFilter !== 'all'
            || $locationFilter !== 'all'
            || $patientId !== null
            || $guestName !== null) {
            return [];
        }

        return $this->requests
            ->pendingRequests($therapistId)
            ->filter(fn (BookingRequest $request): bool => $request->heldDate() >= $start && $request->heldDate() <= $endInclusive)
            ->map(function (BookingRequest $request): array {
                // A proposed time is held for the patient: it shows where it holds, never as booked.
                $held = $request->status === BookingRequestStatus::TimeProposed;
                $startWall = CarbonImmutable::parse($request->heldDate().' '.$request->heldTime(), 'UTC');
                $endAt = $startWall->addMinutes(max(1, (int) $request->duration_min));
                $displayEnd = $endAt->gt($startWall->endOfDay()) ? $startWall->endOfDay() : $endAt;
                $name = $request->patient !== null
                    ? trim((string) $request->patient->user?->fullName())
                    : trim((string) $request->full_name);

                return [
                    'title' => __($held ? 'booking.proposal.calendar_title' : 'booking.physio_calendar.request_title', ['name' => $name !== '' ? $name : __('booking.physio_calendar.request_patient')]),
                    'start' => $startWall->format(self::WALL_FORMAT),
                    'end' => $displayEnd->format(self::WALL_FORMAT),
                    'editable' => false,
                    'startEditable' => false,
                    'durationEditable' => false,
                    'className' => 'appt-fc-event appt-fc-event--pending',
                    'extendedProps' => [
                        'status' => 'pending',
                        'pending_request' => true,
                        'held' => $held,
                        'request_id' => (int) $request->id,
                        'request_key' => $request->cardKey(),
                        'duration_minutes' => (int) $request->duration_min,
                    ],
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function event(AppointmentSchedule $appt, string $practiceTimezone, bool $blockedNumber, ?BookingRequest $onlineRequest): array
    {
        $startWall = CarbonImmutable::parse($this->clock->displayStartAt($appt)->format('Y-m-d H:i:s'), 'UTC');
        $durationMinutes = max(1, (int) $appt->duration);
        $endAt = $startWall->addMinutes($durationMinutes);
        $dayEnd = $startWall->endOfDay();
        $displayEnd = $endAt->gt($dayEnd) ? $dayEnd : $endAt;
        $displayName = filled($appt->guest_patient_name)
            ? trim((string) $appt->guest_patient_name)
            : $this->name($appt->patient?->user);
        $title = $displayName !== '' ? $displayName : '—';
        $online = $appt->source === AppointmentSource::OnlineBooking;
        // FullCalendar 7: `className` (space-separated), not v6 `classNames` array.
        $className = implode(' ', array_values(array_filter([
            'appt-fc-event',
            'appt-fc-event--'.$appt->displayStatusValue(),
            'appt-fc-event-type--'.$appt->type->value,
            'appt-loc-fc-event--'.$appt->location_type->value,
            $endAt->gt($dayEnd) ? 'appt-fc-event--continues-next-day' : null,
            $online ? 'appt-fc-event--online' : null,
            $online ? 'appt-fc-icon--globe' : null,
        ])));

        return [
            'title' => $blockedNumber ? __('booking.physio_calendar.blocked_title', ['name' => $title]) : $title,
            'start' => $startWall->format(self::WALL_FORMAT),
            'end' => $displayEnd->format(self::WALL_FORMAT),
            'editable' => true,
            'startEditable' => true,
            'durationEditable' => true,
            'className' => $className,
            'extendedProps' => [
                'status' => $appt->status->value,
                'type' => $appt->type->value,
                'location_type' => $appt->location_type->value,
                'appointment_id' => (int) $appt->id,
                'is_guest' => $appt->patient_id === null,
                'online_booked' => $online,
                'blocked_number' => $blockedNumber,
                'injury_id' => $appt->injury_id !== null ? (int) $appt->injury_id : null,
                'duration_minutes' => $durationMinutes,
                'continues_next_day' => $endAt->gt($dayEnd),
                'detail' => AppointmentDetailPayload::fromModel(
                    $appt,
                    $displayName,
                    currentPracticeTimezone: $practiceTimezone,
                    onlineBookedAt: $onlineRequest?->created_at?->copy()->timezone($practiceTimezone)->format('M j, Y g:i A'),
                    onlinePatientType: $onlineRequest?->patient_type?->value,
                ),
            ],
        ];
    }

    private function name(?object $user): string
    {
        if ($user === null) {
            return '';
        }

        return trim(collect([
            $user->first_name ?? null,
            $user->middle_name ?? null,
            $user->last_name ?? null,
        ])->filter(fn (mixed $part): bool => filled($part))->implode(' '));
    }
}
