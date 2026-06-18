<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Actions;

use App\Domains\Patients\Models\Patient;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;

final class EnablePortalAccessAction
{
    public function __construct(
        private readonly IAuditLogService $auditLogService,
    ) {}

    /**
     * Mark the patient's portal as setup-initiated by stamping portal_enabled_at.
     * Password generation and SMS delivery happen at patient-creation time via
     * PatientService / AdminCreatePatientAction, not here.
     */
    public function execute(int $patientId, int $adminUserId): void
    {
        $adminUser = User::query()->findOrFail($adminUserId);
        abort_unless($adminUser->role === UserRole::Admin, 403);

        $patient = Patient::query()->with('user')->findOrFail($patientId);
        $user = $patient->user;

        if ($user === null) {
            return;
        }

        // Idempotent guard — do not re-stamp if patient has already logged in.
        if ((bool) $user->account_activated) {
            return;
        }

        $user->forceFill(['portal_enabled_at' => now()])->save();

        $this->auditLogService->log(
            'patient.portal_access_enabled',
            $patient,
            $adminUserId,
            [],
            [
                'patient_id' => $patientId,
                'admin_user_id' => $adminUserId,
            ],
        );
    }
}
