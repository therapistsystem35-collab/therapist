<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Requests;

use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Enums\AppointmentType;
use App\Domains\Appointments\Support\AppointmentFieldGuard;
use Illuminate\Validation\Rule;

/**
 * Bags of the physio calendar (PhysioCalendarController, PhysioAppointmentStatusController) and the
 * patient appointment chain (PhysioAppointmentsChainController). The calendar booking modal posts
 * `new*` fields and the chain modal `booking*` fields; those names are the 422 keys the React modals read.
 */
final class PhysioAppointmentRules
{
    /**
     * @return array<string, list<string>>
     */
    public static function feed(): array
    {
        return [
            // Real dates only: junk once reached Carbon::parse() as a 500. The span is clamped in AppointmentCalendarFeed.
            'start' => ['required', 'string', 'date'],
            'end' => ['required', 'string', 'date', 'after:start'],
            'status' => ['nullable', 'in:all,scheduled,completed,cancelled,missed'],
            'location' => ['nullable', 'in:all,clinic,private'],
            'source' => ['nullable', 'in:all,online'],
            'patient' => ['nullable', 'string'],
            'guest' => ['nullable', 'string', 'max:150'],
        ];
    }

    /**
     * Calendar booking modal: a picked patient file (`selectedPatientId`) or a walk-in name (`newPatient`).
     *
     * @return array<string, list<mixed>>
     */
    public static function calendarBooking(bool $requiresClinicLocation, bool $patientPicked): array
    {
        $rules = [
            'newDate' => ['required', 'date_format:Y-m-d'],
            'newTimeHour' => ['required', 'numeric', 'min:1', 'max:12'],
            'newTimeMinute' => ['required', 'numeric', 'min:0', 'max:59'],
            'newTimePeriod' => ['required', 'in:AM,PM'],
            'newTime' => ['required', 'date_format:H:i'],
            'newDuration' => ['required', 'integer', 'min:'.AppointmentFieldGuard::DURATION_MIN, 'max:'.AppointmentFieldGuard::DURATION_MAX],
            'newType' => ['required', 'in:'.implode(',', AppointmentType::values())],
            'newLocationType' => ['required', 'in:'.implode(',', AppointmentLocationType::values())],
            'newTherapistLocationId' => self::locationRule($requiresClinicLocation, 'newLocationType'),
            'newNotes' => ['nullable', 'string', 'max:'.AppointmentFieldGuard::NOTES_MAX],
        ];

        if ($patientPicked) {
            $rules['selectedPatientId'] = ['required', 'string'];
        } else {
            $rules['newPatient'] = ['required', 'string', 'min:2', 'max:'.AppointmentFieldGuard::GUEST_NAME_MAX];
        }

        return $rules;
    }

    /**
     * Edit of a cancelled appointment: its notes only. Restoring it comes first for any other change.
     *
     * @return array<string, list<string>>
     */
    public static function cancelledEdit(): array
    {
        return ['newNotes' => ['nullable', 'string', 'max:'.AppointmentFieldGuard::NOTES_MAX]];
    }

    /**
     * Patient chain booking modal; the patient comes from the route.
     *
     * @return array<string, list<mixed>>
     */
    public static function chainBooking(bool $requiresClinicLocation): array
    {
        return [
            'bookingDate' => ['required', 'date', 'date_format:Y-m-d'],
            'bookingTimeHour' => ['required', 'numeric', 'min:1', 'max:12'],
            'bookingTimeMinute' => ['required', 'numeric', 'min:0', 'max:59'],
            'bookingTimePeriod' => ['required', 'in:AM,PM'],
            'bookingTime' => ['required', 'date_format:H:i'],
            'bookingDuration' => ['required', 'integer', 'min:'.AppointmentFieldGuard::DURATION_MIN, 'max:'.AppointmentFieldGuard::DURATION_MAX],
            'bookingType' => ['required', 'in:'.implode(',', AppointmentType::values())],
            'bookingLocationType' => ['required', 'in:'.implode(',', AppointmentLocationType::values())],
            'bookingTherapistLocationId' => self::locationRule($requiresClinicLocation, 'bookingLocationType'),
            'bookingNotes' => ['nullable', 'string', 'max:'.AppointmentFieldGuard::NOTES_MAX],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function chainBookingMessages(bool $requiresClinicLocation): array
    {
        return $requiresClinicLocation ? [
            'bookingTherapistLocationId.required_if' => 'Add a clinic location in Settings > Appointment before booking a clinic appointment.',
        ] : [];
    }

    /**
     * Drag or resize on the calendar.
     *
     * @return array<string, list<string>>
     */
    public static function move(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'regex:/^\d{2}:\d{2}(:\d{2})?$/'],
            'duration' => ['nullable', 'integer', 'min:'.AppointmentFieldGuard::DURATION_MIN, 'max:'.AppointmentFieldGuard::DURATION_MAX],
            'confirm_capacity' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function calendarView(): array
    {
        return ['view' => ['required', 'in:day,week,month']];
    }

    /**
     * Status buttons of the appointment detail modal.
     *
     * @return array<string, list<string>>
     */
    public static function status(): array
    {
        return ['status' => ['required', 'in:scheduled,completed,missed,cancelled']];
    }

    /**
     * @return list<mixed>
     */
    private static function locationRule(bool $requiresClinicLocation, string $typeField): array
    {
        return array_values(array_filter([
            $requiresClinicLocation ? 'required_if:'.$typeField.',clinic' : null,
            'nullable',
            Rule::exists('therapist_locations', 'id')->whereNull('deleted_at'),
        ]));
    }
}
