<?php

declare(strict_types=1);

namespace App\Domains\Devices\Interface\Services;

use App\Domains\Devices\DTO\DeviceSessionData;

interface IDeviceSessionService
{
    /**
     * @return array<int, DeviceSessionData>
     */
    public function listForUser(int $userId, string $currentSessionId): array;
}
