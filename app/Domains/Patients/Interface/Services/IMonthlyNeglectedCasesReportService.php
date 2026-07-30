<?php

declare(strict_types=1);

namespace App\Domains\Patients\Interface\Services;

use App\Domains\Patients\DTO\Patient\MonthlyNeglectedCasesReportResultData;
use Carbon\CarbonImmutable;

interface IMonthlyNeglectedCasesReportService
{
    public function send(CarbonImmutable $reportMonth): MonthlyNeglectedCasesReportResultData;
}
