<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Appointments;

use App\Core\Spa\AppointmentDetailPayload;
use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Models\Patient;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * One patient's visits (physio patient appointment chain): the timeline rows with their detail
 * modal, visits per day for the date filter, and the booking modal pickers.
 *
 * @mixin Patient
 */
final class PatientAppointmentsResource extends JsonResource
{
    /**
     * Keep array keys: the duration presets are keyed by minutes (30, 45, ...), and Laravel's resource filter
     * would otherwise turn an all-numeric map into a list (the picker then read "0 min", "1 min", ...).
     */
    public bool $preserveKeys = true;

    /**
     * @param  Collection<int, AppointmentSchedule>  $appointments  newest first
     */
    public function __construct(
        Patient $patient,
        private readonly Collection $appointments,
        private readonly string $practiceZone,
        private readonly BookingFormOptionsResource $options,
    ) {
        parent::__construct($patient);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Patient $patient */
        $patient = $this->resource;
        $today = now()->toDateString();
        $name = trim($patient->fullName());
        $phone = $patient->user?->phone;
        $seed = $this->appointments->first()?->date ?? now();
        $counts = [];

        $rows = $this->appointments->map(function (AppointmentSchedule $appointment) use ($name, $phone, $today, &$counts): array {
            $detail = AppointmentDetailPayload::fromModel($appointment, $name, $phone, $this->practiceZone);
            $date = (string) $detail['date'];
            $counts[$date] = ($counts[$date] ?? 0) + 1;

            return [
                'id' => (string) $detail['editId'],
                'date' => $date,
                'date_label' => $appointment->date->format('D, M j, Y'),
                'time_label' => $detail['timeLabel'],
                'status_value' => $detail['displayStatusValue'],
                'status_label' => $detail['statusLabel'],
                'type_label' => $detail['typeLabel'],
                'type_class' => $detail['typeClass'],
                'duration' => $detail['durationMinutes'],
                'location_label' => $detail['locationLabel'],
                'is_private' => (bool) $detail['isPrivateLocation'],
                'injury_title' => $appointment->injury?->title,
                'notes' => $detail['notes'] !== '' ? $detail['notes'] : null,
                'is_today' => $date === $today,
                'is_upcoming' => $date > $today,
                'is_past' => $date < $today,
                'detail' => [
                    'patient_name' => $detail['patientName'],
                    'date_label' => $detail['dateLabel'],
                    'time_label' => $detail['timeLabel'],
                    'duration_minutes' => $detail['durationMinutes'],
                    'timezone_name' => $detail['timezoneFriendlyName'],
                    'timezone_note' => $detail['timezoneMismatchNote'],
                    'type_label' => $detail['typeLabel'],
                    'type_class' => $detail['typeClass'],
                    'location_label' => $detail['locationLabel'],
                    'is_private' => (bool) $detail['isPrivateLocation'],
                    'status_label' => $detail['statusLabel'],
                    'status_value' => $detail['displayStatusValue'],
                    'is_online' => (bool) $detail['isOnlineBooked'],
                    'phone' => $detail['phone'],
                    'phone_display' => $detail['phoneDisplay'],
                    'notes' => $detail['notes'] !== '' ? $detail['notes'] : null,
                    'reminders_enabled' => (bool) $detail['remindersEnabled'],
                    'can_revert_to_scheduled' => (bool) $detail['canRevertToScheduled'],
                    'has_started' => (bool) $detail['hasStarted'],
                ],
            ];
        })->values()->all();

        return [
            'patient_id' => EncryptedId::encode((int) $patient->id),
            'name' => $name,
            'file_no' => $patient->file_no,
            'initials' => strtoupper(substr((string) ($patient->user?->first_name ?? ''), 0, 1))
                .strtoupper(substr((string) ($patient->user?->last_name ?? ''), 0, 1)),
            'reminders_enabled' => (bool) $patient->appointment_reminders_enabled,
            'today' => $today,
            'seed' => ['year' => (int) $seed->year, 'month' => (int) $seed->month],
            'counts' => $counts,
            'appointments' => $rows,
            ...$this->options->resolve($request),
        ];
    }
}
