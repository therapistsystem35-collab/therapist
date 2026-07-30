<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface\Services;

use App\Core\Export\ExportBinary;
use App\Domains\Users\Models\User;
use Carbon\CarbonImmutable;

interface IMonthlyNeglectedCasesMailer
{
    public function send(User $therapist, CarbonImmutable $reportMonth, int $caseCount, ExportBinary $report): void;
}
