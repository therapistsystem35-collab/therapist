<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Listeners;

use App\Domains\Automation\Actions\SendPatientActivationSmsAction;
use App\Domains\Patients\Models\Patient;
use App\Domains\PatientPortal\Events\PatientPortalAccountCreated;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;

final class SendActivationSmsListener
{
    public function __construct(
        private readonly SendPatientActivationSmsAction $smsAction,
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function handle(PatientPortalAccountCreated $event): void
    {
        $this->smsAction->execute($event->patientUser, $event->plainPassword);

        $patient = Patient::query()
            ->where('user_id', $event->patientUser->id)
            ->latest('id')
            ->first();

        if ($patient !== null) {
            $this->auditLogService->log('patient.portal_sms_sent', $patient);
        }
    }
}
