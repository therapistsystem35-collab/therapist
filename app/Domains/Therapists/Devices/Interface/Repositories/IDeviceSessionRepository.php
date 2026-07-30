<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Devices\Interface\Repositories;

use App\Core\Auth\Models\DeviceFingerprint;
use Illuminate\Support\Collection;

interface IDeviceSessionRepository
{
    /**
     * Live device fingerprints for the user (session_id not null), newest first.
     *
     * @return Collection<int, DeviceFingerprint>
     */
    public function activeDevicesForUser(int $userId): Collection;

    public function findFingerprintForUser(int $userId, int $fingerprintId): ?DeviceFingerprint;
}
