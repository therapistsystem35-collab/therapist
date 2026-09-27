<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Devices\Repositories;

use App\Core\Auth\Models\DeviceFingerprint;
use App\Domains\Therapists\Devices\Interface\Repositories\IDeviceSessionRepository;
use Illuminate\Support\Collection;

final class DeviceSessionRepository implements IDeviceSessionRepository
{
    /**
     * Only live sessions. Revocability is decided from device_fingerprints.session_id
     * alone (see DeviceSessionService), not by joining the sessions table. Under
     * SESSION_DRIVER=redis that table is a best-effort shadow index — treating it
     * as a gate hid the Revoke button for genuinely live devices whenever that
     * shadow row was missing or stale.
     */
    public function activeDevicesForUser(int $userId): Collection
    {
        return DeviceFingerprint::query()
            ->forUser($userId)
            ->whereNotNull('session_id')
            ->orderByDesc('last_seen_at')
            ->get();
    }

    public function findFingerprintForUser(int $userId, int $fingerprintId): ?DeviceFingerprint
    {
        return DeviceFingerprint::query()
            ->forUser($userId)
            ->whereKey($fingerprintId)
            ->first();
    }
}
