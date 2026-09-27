<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Devices\Services;

use App\Core\Auth\Actions\ClearStaleDeviceFingerprintSessionsAction;
use App\Core\Auth\Models\DeviceFingerprint;
use App\Domains\Therapists\Devices\DTO\DeviceSessionData;
use App\Domains\Therapists\Devices\Repositories\DeviceSessionRepository;

/**
 * Therapist self-service device list/revoke presentation (Physio Settings).
 *
 * Owns UX DTOs and revoke-from-list rules only. Persistence, login max-device
 * enforcement, and session destruction live in Core/Auth — call
 * ClearStaleDeviceFingerprintSessionsAction / RevokeUserSessionsAction; never
 * duplicate that logic here.
 */
final class DeviceSessionService
{
    public function __construct(
        private readonly DeviceSessionRepository $repository,
        private readonly ClearStaleDeviceFingerprintSessionsAction $clearStaleSessions,
    ) {}

    public function listForUser(int $userId, string $currentSessionId): array
    {
        // Drop session_ids whose store payload is already gone (Redis TTL / GC)
        // so expired devices disappear from the live list instead of lingering.
        $this->clearStaleSessions->execute($userId, $currentSessionId);

        return $this->repository
            ->activeDevicesForUser($userId)
            ->map(function (DeviceFingerprint $fingerprint) use ($currentSessionId): DeviceSessionData {
                $isCurrent = $fingerprint->session_id === $currentSessionId;

                return new DeviceSessionData(
                    id: (int) $fingerprint->id,
                    browserName: $fingerprint->browser_name,
                    osName: $fingerprint->os_name,
                    isCurrent: $isCurrent,
                    isRevocable: ! $isCurrent,
                );
            })
            ->values()
            ->all();
    }
}
