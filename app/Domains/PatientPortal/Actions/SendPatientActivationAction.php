<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Actions;

use App\Domains\PatientPortal\DTO\SendPatientActivationData;
use App\Domains\PatientPortal\Interface\Services\IAccountActivationService;
use App\Domains\PatientPortal\Services\AccountActivationService;

/**
 * Thin in-domain wrapper. Cross-domain callers must use {@see IAccountActivationService}.
 */
final class SendPatientActivationAction
{
    /** @deprecated Use AccountActivationService::RATE_LIMIT_MESSAGE */
    public const string RATE_LIMIT_MESSAGE = AccountActivationService::RATE_LIMIT_MESSAGE;

    public function __construct(
        private readonly IAccountActivationService $activationService,
    ) {}

    public function execute(SendPatientActivationData $data): void
    {
        $this->activationService->sendPatientActivation(
            $data->patientId,
            $data->phone,
            $data->actorUserId,
        );
    }
}
