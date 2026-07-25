<?php

declare(strict_types=1);

namespace App\Domains\Devices\Services;

use App\Core\Auth\Actions\ClearStaleDeviceFingerprintSessionsAction;
use App\Core\Auth\Models\DeviceFingerprint;
use App\Domains\Devices\DTO\DeviceSessionData;
use App\Domains\Devices\Interface\Repositories\IDeviceSessionRepository;
use App\Domains\Devices\Interface\Services\IDeviceSessionService;
use App\Domains\Devices\Support\IpAddressMasker;

final class DeviceSessionService implements IDeviceSessionService
{
    public function __construct(
        private readonly IDeviceSessionRepository $repository,
        private readonly ClearStaleDeviceFingerprintSessionsAction $clearStaleSessions,
    ) {}

    public function listForUser(int $userId, string $currentSessionId): array
    {
        // Drop session_ids whose store payload is already gone (Redis TTL / GC)
        // so Active / Last seen and isRevocable match real liveness on read.
        $this->clearStaleSessions->execute($userId, $currentSessionId);

        return $this->repository
            ->activeDevicesForUser($userId)
            ->map(function (DeviceFingerprint $fingerprint) use ($currentSessionId): DeviceSessionData {
                $isActive = $fingerprint->session_id !== null;
                $isCurrent = $isActive && $fingerprint->session_id === $currentSessionId;

                return new DeviceSessionData(
                    id: (int) $fingerprint->id,
                    browserName: $fingerprint->browser_name,
                    osName: $fingerprint->os_name,
                    ipAddressMasked: IpAddressMasker::mask($fingerprint->ip_address),
                    lastSeenAt: $fingerprint->last_seen_at,
                    isCurrent: $isCurrent,
                    isRevocable: $isActive && ! $isCurrent,
                    isActive: $isActive,
                );
            })
            ->values()
            ->all();
    }
}
