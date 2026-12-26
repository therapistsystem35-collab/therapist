<?php

declare(strict_types=1);

namespace App\Domains\Booking\Services;

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Booking\Enums\BookingPatientMessage;
use App\Domains\Booking\Enums\BookingPatientType;
use App\Domains\Booking\Jobs\SendBookingPatientMessageJob;
use App\Domains\Booking\Models\BookingRequest;
use App\Domains\Therapists\Models\TherapistLocation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Queues a WhatsApp to a new patient about their online booking; a returning patient gets none. What the message says (name, day, time, place) is
 * read now, so it still reads right when the appointment is gone by the time the queue sends it.
 *
 * Off (`booking.patient_updates`) until the new templates are approved by Meta. A failure to queue is
 * reported and never breaks the booking action that asked.
 */
final class BookingPatientMessages
{
    public static function enabled(): bool
    {
        return (bool) config('booking.enabled') && (bool) config('booking.patient_updates');
    }

    /**
     * @param  array{date: string, time: string}|null  $slot  the time to name, when it is not the appointment's own
     */
    public function send(BookingPatientMessage $kind, int $requestId, ?AppointmentSchedule $appointment = null, ?array $slot = null): void
    {
        if (! self::enabled()) {
            return;
        }

        DB::afterCommit(function () use ($kind, $requestId, $appointment, $slot): void {
            try {
                $this->queue($kind, $requestId, $appointment, $slot);
            } catch (Throwable $e) {
                report($e);
            }
        });
    }

    private function queue(BookingPatientMessage $kind, int $requestId, ?AppointmentSchedule $appointment, ?array $slot): void
    {
        $request = BookingRequest::query()->with('patient.user')->find($requestId);

        // A returning patient gets no booking WhatsApp at all.
        if ($request === null || $request->patient_type === BookingPatientType::Returning) {
            return;
        }

        $appointment ??= $request->appointment_schedule_id !== null
            ? AppointmentSchedule::query()->find($request->appointment_schedule_id)
            : null;
        // The name the therapist gave the patient file, not the one typed on the public page.
        $patient = $appointment?->patient_id !== null
            ? $appointment?->patient()->withTrashed()->with('user')->first()
            : $request->patient;
        $name = trim((string) $patient?->user?->fullName());
        $name = $name !== '' ? $name : trim((string) ($appointment?->guest_patient_name ?: $request->full_name));
        $locationId = $appointment !== null ? $appointment->therapist_location_id : $request->therapist_location_id;
        $location = $locationId !== null ? TherapistLocation::withTrashed()->find((int) $locationId) : null;

        SendBookingPatientMessageJob::dispatch(
            $requestId,
            $kind->value,
            $appointment !== null ? (int) $appointment->id : null,
            $name,
            $slot['date'] ?? ($appointment?->date ?? $request->date)->toDateString(),
            $slot['time'] ?? substr((string) ($appointment?->time ?? $request->start_time), 0, 5),
            $location?->id !== null ? (int) $location->id : null,
            (string) Str::uuid(),
        );
    }
}
