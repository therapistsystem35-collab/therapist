<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Analytics\Support\AnalyticsPeriodResolver;
use App\Domains\Analytics\Admin\Actions\CaptureAdminAnalyticsDailySnapshotAction;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

final class BackfillAdminAnalyticsSnapshotsCommand extends Command
{
    protected $signature = 'theralink:backfill-admin-analytics-snapshots
        {--from= : First day to backfill (Y-m-d, Beirut)}
        {--to= : Last day to backfill (Y-m-d, Beirut). Defaults to yesterday}
        {--dry-run : Count rows without writing}';

    protected $description = 'Recompute event metrics (sessions, patients, cases, messages, AI, revenue) for past days. State columns are never backfilled.';

    public function handle(CaptureAdminAnalyticsDailySnapshotAction $action): int
    {
        $zone = AnalyticsPeriodResolver::PLATFORM_TIMEZONE;
        $fromOption = (string) $this->option('from');

        if ($fromOption === '') {
            $this->error('Pass --from=YYYY-MM-DD.');

            return self::INVALID;
        }

        try {
            $from = CarbonImmutable::createFromFormat('!Y-m-d', $fromOption, $zone);
            $to = $this->option('to')
                ? CarbonImmutable::createFromFormat('!Y-m-d', (string) $this->option('to'), $zone)
                : CarbonImmutable::now($zone)->subDay()->startOfDay();
        } catch (\Throwable) {
            $this->error('Dates must be valid Y-m-d values.');

            return self::INVALID;
        }

        if ($to->lessThan($from)) {
            $this->error('--to must not be before --from.');

            return self::INVALID;
        }

        $dry = (bool) $this->option('dry-run');
        $days = 0;
        $rows = 0;

        for ($day = $from; $day->lessThanOrEqualTo($to); $day = $day->addDay()) {
            $rows += $action->execute($day, eventsOnly: true, dryRun: $dry);
            $days++;
        }

        $this->info(sprintf('%s %d day(s), %d therapist row(s).', $dry ? 'Would backfill' : 'Backfilled', $days, $rows));

        return self::SUCCESS;
    }
}
