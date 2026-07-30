<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface\Repositories;

use Carbon\CarbonImmutable;

interface IMonthlyNeglectedCasesReportDeliveryRepository
{
    public function claim(int $therapistUserId, CarbonImmutable $reportMonth): ?int;

    public function markSent(int $deliveryId): bool;

    public function markFailed(int $deliveryId, string $failureType): void;
}
