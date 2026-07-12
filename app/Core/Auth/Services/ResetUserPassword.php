<?php

declare(strict_types=1);

namespace App\Core\Auth\Services;

use App\Core\Auth\Actions\RevokeUserSessionsAction;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Users\Models\User;
use App\Core\Logging\LogRedactor;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetUserPassword implements ResetsUserPasswords
{
    use PasswordValidationRules;

    public function __construct(
        private readonly RevokeUserSessionsAction $revokeUserSessionsAction,
        private readonly IAuditLogService $auditLogService,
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
            'user.other_sessions_revoked_on_reset',
            $user,
            (int) $user->id,
            [],
            [
                'user_id' => (int) $user->id,
                'revoked_session_count' => $revokedCount,
            ],
        );

        Log::info('PasswordReset: password reset completed', [
            'user_id' => (int) $user->id,
            'masked_contact' => LogRedactor::maskContact((string) $user->email),
            'revoked_session_count' => $revokedCount,
        ]);
    }
}
