<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Support;

use App\Domains\Appointments\DTO\CreateAppointmentData;
use App\Domains\Appointments\DTO\UpdateAppointmentData;
use App\Domains\Appointments\Enums\AppointmentLocationType;
use App\Domains\Appointments\Exceptions\InvalidAppointmentDataException;
use App\Domains\Patients\Repositories\PhysioPatientListRepository;

final class AppointmentFieldGuard
{
    public const int DURATION_MIN = 1;

    public const int DURATION_MAX = 480;

    public const int GUEST_NAME_MAX = 150;

    public const int NOTES_MAX = 5000;

    public static function ambiguousOwnedPatientNameMessage(string $typedName): string
    {
        $label = trim($typedName);

        return $label === ''
            ? 'Multiple patients share this name. Select one from the list.'
            : sprintf(
                'Multiple patients named “%s”. Select one from the list instead of typing the name.',
                $label,
            );
    }

    /**
     * When the therapist typed a guest name, map it to a single owned patient if
     * the full name matches exactly (case-insensitive). Homonyms stay ambiguous.
     */
    public static function resolveOwnedPatientForTypedGuestName(
        int $therapistUserId,
        string $typedName,
        PhysioPatientListRepository $patients,
    ): AppointmentTypedPatientNameResolution {
        $trimmed = trim($typedName);

        if ($trimmed === '') {
            return AppointmentTypedPatientNameResolution::guest();
        }

        $matches = $patients->listOwnedPatientIdsByExactFullName($therapistUserId, $trimmed);

        return match (count($matches)) {
            0 => AppointmentTypedPatientNameResolution::guest(),
            1 => AppointmentTypedPatientNameResolution::linked($matches[0]),
            default => AppointmentTypedPatientNameResolution::ambiguous(),
        };
    }

    public static function assertValidForCreate(CreateAppointmentData $data): void
    {
        self::assertDuration($data->duration);
        self::assertGuestNameLength($data->guestPatientName);
        self::assertPatientOrGuestExclusive($data->patientId, $data->guestPatientName);
        self::assertLocationTypeConsistency($data->locationType, $data->therapistLocationId);
    }

    public static function assertValidForUpdate(UpdateAppointmentData $data): void
    {
        self::assertDuration($data->duration);
        self::assertLocationTypeConsistency($data->locationType, $data->therapistLocationId);

        if ($data->updatePatient) {
            self::assertGuestNameLength($data->guestPatientName);
            self::assertPatientOrGuestExclusive($data->patientId, $data->guestPatientName);
        }
    }

    /**
     * Only guards against a Private appointment carrying a clinic location —
     * NOT the reverse (Clinic without a location id is allowed at this layer
     * so direct service callers / legacy data aren't broken). The Clinic ⇒
     * location-required rule is enforced where the therapist actually picks
     * one: the Livewire form validation on each booking surface.
     */
    public static function assertLocationTypeConsistency(
        AppointmentLocationType $locationType,
        ?int $therapistLocationId,
    ): void {
        if ($locationType === AppointmentLocationType::Private && $therapistLocationId !== null) {
            throw new InvalidAppointmentDataException('A private appointment cannot have a clinic location.');
        }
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
}
