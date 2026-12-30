<?php

declare(strict_types=1);

namespace App\Domains\Patients\Jobs;

use App\Domains\Patients\Services\MonthlyNeglectedCasesReportService;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class SendMonthlyNeglectedCasesReportJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(
        public readonly int $therapistUserId,
        public readonly string $reportMonth,
    ) {
        // Its $timeout is above the 'redis' connection's 90 s retry_after (config/queue.php 'long').
        $this->onConnection('long');
    }

    public function handle(MonthlyNeglectedCasesReportService $reportService): void
    {
        $reportService->deliverForTherapist(
            $this->therapistUserId,
            CarbonImmutable::parse($this->reportMonth)->startOfMonth(),
        );
    }
}
