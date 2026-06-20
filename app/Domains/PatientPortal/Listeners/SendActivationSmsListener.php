<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Listeners;

use App\Domains\Automation\Actions\SendPatientActivationSmsAction;
use App\Domains\Patients\Models\Patient;
use App\Domains\PatientPortal\Events\PatientPortalAccountCreated;
use App\Domains\PatientPortal\Interface\Services\IAccountActivationService;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;

final class SendActivationSmsListener
{
    public function __construct(
        private readonly SendPatientActivationSmsAction $smsAction,
        private readonly IAccountActivationService $activationService,
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function handle(PatientPortalAccountCreated $event): void
    {
        $activationUrl = $this->activationService->issueActivationUrl($event->patientUser);

        $this->smsAction->execute($event->patientUser, $activationUrl);

        $patient = Patient::query()
            ->where('user_id', $event->patientUser->id)
            ->latest('id')
            ->first();

        if ($patient !== null) {
            $this->auditLogService->log('patient.portal_sms_sent', $patient);
        }
    }
}
