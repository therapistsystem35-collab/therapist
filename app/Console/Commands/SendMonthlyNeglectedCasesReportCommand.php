<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Patients\Services\MonthlyNeglectedCasesReportService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

final class SendMonthlyNeglectedCasesReportCommand extends Command
{
    protected $signature = 'theralink:send-monthly-neglected-cases-report';

    protected $description = 'Queue monthly overdue-case workbooks for eligible therapists.';

    public function __construct(
        private readonly MonthlyNeglectedCasesReportService $reportService,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $result = $this->reportService->send(
            CarbonImmutable::today((string) config('app.timezone'))->startOfMonth(),
        );

        $this->info("Dispatched {$result->dispatched} monthly neglected-cases report job(s).");

        return self::SUCCESS;
    }
}
