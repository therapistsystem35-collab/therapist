<?php

declare(strict_types=1);

namespace App\Domains\Patients\Actions\Admin;

use App\Domains\PatientPortal\Services\AccountActivationService;
use App\Domains\Patients\DTO\Patient\AdminUpdateGuardianContactData;
use App\Domains\Patients\Services\AdminPatientService;

final readonly class UpdateGuardianContactAction
{
    public function __construct(
        private AdminPatientService $adminPatientService,
        private AccountActivationService $activationService,
    ) {}

    public function execute(AdminUpdateGuardianContactData $data, int $patientId, int $actorUserId): void
    {
        $result = $this->adminPatientService->updateGuardianContact($data, $patientId, $actorUserId);

        if ($result['phone_changed']) {
            $this->activationService->invalidatePendingActivationTokens($result['guardian']);
            $this->activationService->releaseActivationSendSlot($result['guardian']);
        }
    }
}
