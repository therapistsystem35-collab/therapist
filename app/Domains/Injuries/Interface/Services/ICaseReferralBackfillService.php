<?php

declare(strict_types=1);

namespace App\Domains\Injuries\Interface\Services;

interface ICaseReferralBackfillService
{
    /**
     * @return array<string, mixed>
     */
    public function run(bool $dryRun = true): array;
}
