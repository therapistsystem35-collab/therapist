<?php

declare(strict_types=1);

namespace App\Core\Auth\Services;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Core\Auth\Actions\RevokeUserSessionsAction;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetUserPassword implements ResetsUserPasswords
{
    use PasswordValidationRules;

    public function __construct(
        private readonly RevokeUserSessionsAction $revokeUserSessionsAction,
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * Validate and reset the user's forgotten password.
     *
     * @param  array<string, string>  $input
     */
    public function reset(User $user, array $input): void
    {
        Validator::make($input, [
            'password' => $this->passwordRules(),
        ])->validate();

        $user->forceFill([
            'password' => $input['password'],
        ])->save();

        $revokedCount = $this->revokeUserSessionsAction->execute(
            $user->fresh(),
            rotateRememberToken: true,
        );

        $this->auditLogService->log(
            AuditAction::UserOtherSessionsRevokedOnReset,
            $user,
            (int) $user->id,
            [],
            [
                'user_id' => (int) $user->id,
                'revoked_session_count' => $revokedCount,
            ],
        );

        $this->auditLogService->log(
            AuditAction::UserPasswordResetCompleted,
            $user,
            (int) $user->id,
            [],
            [
                'user_id' => (int) $user->id,
                'revoked_session_count' => $revokedCount,
            ],
        );
    }
}
