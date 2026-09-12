<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Services;

use App\Domains\PatientPortal\DTO\PatientCaseReportEmailRecipientData;
use App\Domains\PatientPortal\Interface\Services\IAccountActivationService;
use App\Domains\Patients\Models\Patient;
use App\Domains\Users\Presenters\UserNamePresenter;

final class PatientCaseReportEmailRecipientResolver
{
    public function __construct(
        private readonly IAccountActivationService $activationService,
    ) {}

    public function resolve(Patient $patient): ?PatientCaseReportEmailRecipientData
    {
        $patient->loadMissing('user');
        $patientUser = $patient->user;

        if ($patientUser === null) {
            return null;
        }

        $target = $this->activationService->resolveActivationTargetUser($patientUser);
        $kind = (int) $target->id === (int) $patientUser->id ? 'patient' : 'guardian';
        $name = trim(UserNamePresenter::format($target));
        $email = trim((string) ($target->email ?? ''));

        return new PatientCaseReportEmailRecipientData(
            userId: (int) $target->id,
            kind: $kind,
            name: $name !== '' ? $name : ucfirst($kind),
            email: $email !== '' ? $email : null,
        );
    }
}
