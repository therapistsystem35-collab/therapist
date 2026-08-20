<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Injuries\Interface\Services\ICaseReferralBackfillService;
use Illuminate\Console\Command;

final class BackfillCaseReferralDataCommand extends Command
{
    protected $signature = 'theralink:backfill-case-referral-data {--dry-run : Build the report without writing any case data}';

    protected $description = 'Backfill case-scoped referral and activities fields from legacy patient-level data.';

    public function __construct(
        private readonly ICaseReferralBackfillService $backfillService,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $this->info($dryRun
            ? 'Running case referral backfill in dry-run mode.'
            : 'Running case referral backfill in write mode.');

        $report = $this->backfillService->run($dryRun);

        $this->table(
            ['Metric', 'Count'],
            [
                ['Processed patients', (string) $report['processed_patients']],
                ['Backfilled cases', (string) $report['backfilled_cases']],
                ['Flagged cases', (string) $report['flagged_cases']],
                ['Skipped patients', (string) $report['skipped_patients']],
                ['Unchanged cases', (string) $report['unchanged_cases']],
            ],
        );

        $this->line('Report file: '.$report['report_path']);

        return self::SUCCESS;
    }
}
