<?php

declare(strict_types=1);

namespace App\Domains\Devices\Interface\Repositories;

use App\Core\Auth\Models\DeviceFingerprint;
use Illuminate\Support\Collection;

interface IDeviceSessionRepository
{
    /**
     * All device fingerprints for the user, newest last_seen_at first.
     *
     * @return Collection<int, DeviceFingerprint>
     */
    public function activeDevicesForUser(int $userId): Collection;

    public function findFingerprintForUser(int $userId, int $fingerprintId): ?DeviceFingerprint;
}
