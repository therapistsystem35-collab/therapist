<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Support;

use App\Domains\Appointments\DTO\CreateAppointmentData;
use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Exceptions\InvalidAppointmentDataException;
use Carbon\Carbon;

final class AppointmentFieldGuard
{
    public const int DURATION_MIN = 1;

    public const int DURATION_MAX = 480;

    public const int GUEST_NAME_MAX = 150;

    public const int NOTES_MAX = 5000;

    public static function assertValidForCreate(CreateAppointmentData $data): void
    {
        self::assertDuration($data->duration);
        self::assertGuestNameLength($data->guestPatientName);
        self::assertPatientOrGuestExclusive($data->patientId, $data->guestPatientName);
        self::assertCreateDateNotInPast($data->date);
    }

    public static function assertValidForUpdate(UpdateAppointmentData $data): void
    {
        self::assertDuration($data->duration);
    }

    public static function assertDuration(int $durationMinutes): void
    {
        if ($durationMinutes < self::DURATION_MIN || $durationMinutes > self::DURATION_MAX) {
            throw new InvalidAppointmentDataException(
                sprintf('Duration must be between %d and %d minutes.', self::DURATION_MIN, self::DURATION_MAX),
            );
        }
    }

    public static function assertGuestNameLength(?string $guestPatientName): void
    {
        if ($guestPatientName === null) {
            return;
        }

        $trimmed = trim($guestPatientName);

        if ($trimmed === '') {
            return;
        }

        if (mb_strlen($trimmed) > self::GUEST_NAME_MAX) {
            throw new InvalidAppointmentDataException(
                sprintf('Walk-in patient name must not exceed %d characters.', self::GUEST_NAME_MAX),
            );
        }
    }

    public static function assertPatientOrGuestExclusive(?int $patientId, ?string $guestPatientName): void
    {
        $hasPatient = $patientId !== null;
        $guestTrimmed = $guestPatientName !== null ? trim($guestPatientName) : '';
        $hasGuest = $guestTrimmed !== '';

        if ($hasPatient && $hasGuest) {
            throw new InvalidAppointmentDataException(
                'An appointment must be linked to either a patient profile or a walk-in name, not both.',
            );
        }

        if (! $hasPatient && ! $hasGuest) {
            abort(422, 'A patient name is required when no profile is selected.');
        }
    }

    public static function assertCreateDateNotInPast(string $date): void
    {
        try {
            $appointmentDate = Carbon::createFromFormat('Y-m-d', $date)->startOfDay();
        } catch (\Throwable) {
            throw new InvalidAppointmentDataException('Please enter a valid appointment date.');
        }

        if ($appointmentDate->lt(Carbon::today()->startOfDay())) {
            throw new InvalidAppointmentDataException('Appointment date cannot be in the past.');
        }
    }
}
