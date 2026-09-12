<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Services;

use App\Domains\Appointments\DTO\AppointmentReminderRecipientData;
use App\Domains\Appointments\Interface\Repositories\IAppointmentReminderRepository;
use App\Domains\Appointments\Interface\Services\IAppointmentReminderRecipientResolver;
use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Users\Support\PhoneE164Normalizer;
use App\Domains\Users\Models\User;
use App\Domains\Users\Presenters\UserNamePresenter;

final class AppointmentReminderRecipientResolver implements IAppointmentReminderRecipientResolver
{
    public function __construct(
        private readonly IAppointmentReminderRepository $repository,
        private readonly PhoneE164Normalizer $phoneNormalizer,
    ) {}

    public function resolve(AppointmentSchedule $appointment): ?AppointmentReminderRecipientData
    {
        if ($appointment->patient_id === null) {
            return null;
        }

        $patient = $this->repository->findPatientRelationship((int) $appointment->patient_id);
        $patientUser = $patient?->user;

        if ($patientUser !== null) {
            $phone = $this->validPhone($patientUser->phone);

            if ($phone !== null) {
                return $this->recipient($patientUser, $phone, 'patient', 'Patient');
            }
        }

        foreach ($this->repository->guardianLinksForPatient((int) $appointment->patient_id) as $link) {
            $guardian = $link->guardianUser;

            if ($guardian === null) {
                continue;
            }

            $phone = $this->validPhone($guardian->phone);

            if ($phone !== null) {
                return $this->recipient($guardian, $phone, 'guardian', 'Guardian');
            }
        }

        return null;
    }

    private function validPhone(?string $phone): ?string
    {
        $normalized = $this->phoneNormalizer->formatOrBlank($phone);

        if ($normalized === null || preg_match('/^\+[1-9]\d{6,14}$/', $normalized) !== 1) {
            return null;
        }

        return $normalized;
    }

    private function recipient(
        User $user,
        string $phone,
        string $kind,
        string $fallbackName,
    ): AppointmentReminderRecipientData {
        $name = trim(UserNamePresenter::format($user));

        return new AppointmentReminderRecipientData(
            phone: $phone,
            recipientName: $name !== '' ? $name : $fallbackName,
            recipientKind: $kind,
            recipientUserId: (int) $user->id,
        );
    }
}
