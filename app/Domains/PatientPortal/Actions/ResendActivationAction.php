<?php

declare(strict_types=1);

namespace App\Domains\PatientPortal\Actions;

use App\Domains\Automation\Actions\SendPatientActivationSmsAction;
use App\Domains\Automation\Exceptions\ActivationRateLimitException;
use App\Domains\Automation\Support\PortalPasswordGenerator;
use App\Domains\Patients\Models\Patient;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

final class ResendActivationAction
{
    /** Maximum resend attempts per patient per hour. */
    private const int MAX_RESENDS_PER_HOUR = 3;

    public function __construct(
        private readonly SendPatientActivationSmsAction $smsAction,
        private readonly IAuditLogService $auditLogService,
    ) {}

    public function execute(int $patientId, int $adminUserId): void
    {
        $adminUser = User::query()->findOrFail($adminUserId);
        abort_unless($adminUser->role === UserRole::Admin, 403);

        $patient = Patient::query()->with('user')->findOrFail($patientId);
        $user = $patient->user;

        if ($user === null) {
            return;
        }

        // Only callable when portal is not yet activated.
        if ((bool) $user->account_activated) {
            return;
        }

        $rateLimitKey = 'portal-activation:'.$user->id;

        if (RateLimiter::tooManyAttempts($rateLimitKey, self::MAX_RESENDS_PER_HOUR)) {
            throw new ActivationRateLimitException(
                'Too many activation messages sent. Try again in an hour.'
            );
        }

        RateLimiter::hit($rateLimitKey, 3600);

        $plainPassword = PortalPasswordGenerator::generate();

        $user->forceFill([
            'password' => Hash::make($plainPassword),
            'portal_enabled_at' => now(),
            'is_temporary_password' => true,
        ])->save();

        $this->smsAction->execute($user, $plainPassword);

        $this->auditLogService->log(
            'patient.portal_activation_resent',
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
