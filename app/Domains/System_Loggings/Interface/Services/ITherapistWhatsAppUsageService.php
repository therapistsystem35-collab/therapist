<?php

declare(strict_types=1);

namespace App\Domains\System_Loggings\Interface\Services;

use App\Domains\System_Loggings\DTO\TherapistWhatsAppUsageDTO;

interface ITherapistWhatsAppUsageService
{
    public function getUsage(
        int $therapistUserId,
        string $period,
        ?string $dateFrom,
        ?string $dateTo,
    ): TherapistWhatsAppUsageDTO;
}
