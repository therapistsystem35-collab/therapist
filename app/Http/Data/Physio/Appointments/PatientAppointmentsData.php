<?php

declare(strict_types=1);

namespace App\Http\Data\Physio\Appointments;

use App\Core\Spa\AppointmentDetailPayload;
use App\Core\Support\EncryptedId;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Models\Patient;
use Illuminate\Support\Collection;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * GET /api/physio/patients/{patient}/appointments: one patient's visits, newest first, with the pickers of the
 * booking modal (the same fields as BookingFormOptionsData, at the top level).
 */
#[MapOutputName(SnakeCaseMapper::class)]
final class PatientAppointmentsData extends Data
{
    /**
     * @param  array<string, int>  $counts  visits per Y-m-d
     * @param  list<PatientAppointmentData>  $appointments
     * @param  list<BookingLocationChoiceData>  $locations
     * @param  array<string, string>  $durations  minutes => label
     * @param  array<string, string>  $types  type value => label
     */
    public function __construct(
        public string $patientId,
        public string $name,
        public ?string $fileNo,
        public string $initials,
        public bool $remindersEnabled,
        /** Y-m-d */
        public string $today,
        public CalendarSeedData $seed,
        public array $counts,
        public array $appointments,
        public array $locations,
        public string $defaultLocationId,
        public bool $requiresClinicLocation,
        public array $durations,
        public array $types,
    ) {}

    /**
     * @param  Collection<int, AppointmentSchedule>  $appointments  newest first
     */
    public static function forPatient(Patient $patient, Collection $appointments, string $practiceZone, BookingFormOptionsData $options): self
    {
        $today = now()->toDateString();
        $name = trim($patient->fullName());
        $phone = $patient->user?->phone;
        $seed = $appointments->first()->date ?? now();
        $counts = [];

        $rows = $appointments->map(static function (AppointmentSchedule $appointment) use ($name, $phone, $today, $practiceZone, &$counts): PatientAppointmentData {
            $detail = AppointmentDetailPayload::fromModel($appointment, $name, $phone, $practiceZone);
            $date = (string) $detail['date'];
            $counts[$date] = ($counts[$date] ?? 0) + 1;
            $notes = $detail['notes'] !== '' ? $detail['notes'] : null;

            return new PatientAppointmentData(
                id: (string) $detail['editId'],
                date: $date,
                dateLabel: $appointment->date->format('D, M j, Y'),
                timeLabel: $detail['timeLabel'],
                statusValue: $detail['displayStatusValue'],
                statusLabel: $detail['statusLabel'],
                typeLabel: $detail['typeLabel'],
                typeClass: $detail['typeClass'],
                duration: $detail['durationMinutes'],
                locationLabel: $detail['locationLabel'],
                isPrivate: (bool) $detail['isPrivateLocation'],
                injuryTitle: $appointment->injury?->title,
                notes: $notes,
                isToday: $date === $today,
                isUpcoming: $date > $today,
                isPast: $date < $today,
                detail: new PatientAppointmentDetailData(
                    patientName: $detail['patientName'],
                    dateLabel: $detail['dateLabel'],
                    timeLabel: $detail['timeLabel'],
                    durationMinutes: $detail['durationMinutes'],
                    timezoneName: $detail['timezoneFriendlyName'],
                    timezoneNote: $detail['timezoneMismatchNote'],
                    typeLabel: $detail['typeLabel'],
                    typeClass: $detail['typeClass'],
                    locationLabel: $detail['locationLabel'],
                    isPrivate: (bool) $detail['isPrivateLocation'],
                    statusLabel: $detail['statusLabel'],
                    statusValue: $detail['displayStatusValue'],
                    isOnline: (bool) $detail['isOnlineBooked'],
                    phone: $detail['phone'],
                    phoneDisplay: $detail['phoneDisplay'],
                    notes: $notes,
                    remindersEnabled: (bool) $detail['remindersEnabled'],
                    canRevertToScheduled: (bool) $detail['canRevertToScheduled'],
                    hasStarted: (bool) $detail['hasStarted'],
                ),
            );
        })->values()->all();

        return new self(
            patientId: EncryptedId::encode((int) $patient->id),
            name: $name,
            fileNo: $patient->file_no,
            initials: strtoupper(substr((string) ($patient->user->first_name ?? ''), 0, 1))
                .strtoupper(substr((string) ($patient->user->last_name ?? ''), 0, 1)),
            remindersEnabled: (bool) $patient->appointment_reminders_enabled,
            today: $today,
            seed: new CalendarSeedData(year: (int) $seed->year, month: (int) $seed->month),
            counts: $counts,
            appointments: $rows,
            locations: $options->locations,
            defaultLocationId: $options->defaultLocationId,
            requiresClinicLocation: $options->requiresClinicLocation,
            durations: $options->durations,
            types: $options->types,
        );
    }
}
