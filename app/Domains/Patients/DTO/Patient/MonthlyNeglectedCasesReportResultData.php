<?php

declare(strict_types=1);

namespace App\Domains\Patients\DTO\Patient;

final readonly class MonthlyNeglectedCasesReportResultData
{
    public function __construct(
        public int $dispatched,
    ) {}
}
