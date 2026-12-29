<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Devices\Actions;

use App\Core\Audit\Enums\AuditAction;
use App\Core\Audit\Services\AuditLogService;
use App\Core\Auth\Actions\RevokeUserSessionsAction;
use App\Domains\Therapists\Devices\Exceptions\DeviceSessionNotRevocableException;
use App\Domains\Therapists\Devices\Repositories\DeviceSessionRepository;
use App\Domains\Users\Models\User;

final class RevokeDeviceSessionAction
{
    public function __construct(
        private readonly DeviceSessionRepository $repository,
        private readonly RevokeUserSessionsAction $revokeUserSessionsAction,
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * Revoke one other device's session on behalf of the therapist viewing
     * their own Devices list. Never revokes the caller's own current session.
     */
    public function execute(User $actingUser, int $fingerprintId, string $currentSessionId): void
    {
        $fingerprint = $this->repository->findFingerprintForUser((int) $actingUser->id, $fingerprintId);

        if ($fingerprint === null) {
            throw DeviceSessionNotRevocableException::notOwnedByUser();
        }

        if ($fingerprint->session_id === null) {
            throw DeviceSessionNotRevocableException::alreadyLoggedOut();
        }

        if ($fingerprint->session_id === $currentSessionId) {
            throw DeviceSessionNotRevocableException::currentDevice();
        }

        $sessionId = $fingerprint->session_id;

        $revoked = $this->revokeUserSessionsAction->executeForSession($actingUser, $sessionId);

        if (! $revoked) {
            throw DeviceSessionNotRevocableException::alreadyLoggedOut();
        }

        $this->auditLogService->log(
            AuditAction::DeviceSessionRevoked,
            $actingUser,
            (int) $actingUser->id,
            [
                'fingerprint_id' => $fingerprint->id,
                'browser_name' => $fingerprint->browser_name,
                'os_name' => $fingerprint->os_name,
                'ip_address' => $fingerprint->ip_address,
                'session_id' => $sessionId,
            ],
            ['revoked_at' => now()->toIso8601String()],
        );
    }
}
