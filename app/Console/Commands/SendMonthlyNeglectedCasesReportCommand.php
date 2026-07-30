<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Patients\Interface\Services\IMonthlyNeglectedCasesReportService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

final class SendMonthlyNeglectedCasesReportCommand extends Command
{
    protected $signature = 'theralink:send-monthly-neglected-cases-report';

    protected $description = 'Email therapists their monthly workbook of overdue open cases.';

    public function __construct(
        private readonly IMonthlyNeglectedCasesReportService $reportService,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $result = $this->reportService->send(
            CarbonImmutable::today((string) config('app.timezone'))->startOfMonth(),
        );

        $this->info(
            "Sent {$result->sent}; no cases {$result->withoutCases}; no email {$result->withoutEmail}; "
            ."duplicates {$result->duplicates}; failed {$result->failed}.",
        );

        return self::SUCCESS;
    }
}
