<?php

declare(strict_types=1);

namespace App\Core\Auth\Actions;

use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\System_Loggings\Interface\Services\IAuditLogService;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;

final class AdminResetUserPasswordAction
{
    public function __construct(
        private readonly IAuditLogService $auditLogService,
        private readonly RevokeUserSessionsAction $revokeUserSessionsAction,
    ) {}

    public function execute(User $user, string $password): void
    {
        AccountActivationToken::query()
            ->where('user_id', $user->id)
            ->whereNull('consumed_at')
            ->delete();

        $updates = [
            'password' => Hash::make($password),
        ];

        if ($user->portal_enabled_at === null) {
            $updates['portal_enabled_at'] = now();
        }

        $user->update($updates);

        $revokedCount = $this->revokeUserSessionsAction->execute(
            $user->fresh(),
            rotateRememberToken: true,
        );

        $action = match ($user->role) {
            UserRole::Therapist => 'therapist.password_reset_by_admin',
            UserRole::Patient => 'patient.password_reset_by_admin',
            default => throw new InvalidArgumentException('Password reset is only supported for therapist and patient accounts.'),
        };

        $this->auditLogService->log(
            $action,
            $user,
            auth()->id() !== null ? (int) auth()->id() : null,
            [],
            [
                'user_id' => (int) $user->id,
                'revoked_session_count' => $revokedCount,
            ],
        );
    }
}
