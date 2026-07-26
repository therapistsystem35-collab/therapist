<?php

declare(strict_types=1);

namespace App\Domains\Therapists\Devices\Interface\Services;

use App\Domains\Therapists\Devices\DTO\DeviceSessionData;

interface IDeviceSessionService
{
    /**
     * @return array<int, DeviceSessionData>
     */
    public function listForUser(int $userId, string $currentSessionId): array;
}
