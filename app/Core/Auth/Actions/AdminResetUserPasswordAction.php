<?php

declare(strict_types=1);

namespace App\Core\Auth\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Domains\PatientPortal\Models\AccountActivationToken;
use App\Domains\Users\Enums\UserRole;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;

final class AdminResetUserPasswordAction
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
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
            UserRole::Therapist => AuditAction::TherapistPasswordResetByAdmin,
            UserRole::Patient => AuditAction::PatientPasswordResetByAdmin,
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
