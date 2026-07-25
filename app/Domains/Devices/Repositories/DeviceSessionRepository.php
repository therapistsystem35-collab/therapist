<?php

declare(strict_types=1);

namespace App\Domains\Devices\Repositories;

use App\Core\Auth\Models\DeviceFingerprint;
use App\Domains\Devices\Interface\Repositories\IDeviceSessionRepository;
use Illuminate\Support\Collection;

final class DeviceSessionRepository implements IDeviceSessionRepository
{
    /**
     * Note: revocability is decided from device_fingerprints.session_id alone
     * (see DeviceSessionService), not by joining the sessions table here. Under
     * SESSION_DRIVER=redis that table is a best-effort shadow index populated
     * by a side listener on the Login event, not the authoritative session
     * store — treating it as a gate hid the Revoke button for genuinely live
     * devices whenever that shadow row was missing or stale.
     */
    public function activeDevicesForUser(int $userId): Collection
    {
        return DeviceFingerprint::query()
            ->forUser($userId)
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
