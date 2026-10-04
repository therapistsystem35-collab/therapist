<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Analytics\Admin\Actions\CaptureAdminAnalyticsDailySnapshotAction;
use Illuminate\Console\Command;

final class CaptureAdminAnalyticsDailySnapshotCommand extends Command
{
    protected $signature = 'theralink:capture-admin-analytics-snapshot';

    protected $description = 'Capture yesterday’s aggregate Admin Analytics snapshot.';

    public function handle(CaptureAdminAnalyticsDailySnapshotAction $action): int
    {
        $count = $action->execute();
        $this->info("Captured {$count} therapist analytics snapshots.");

        return self::SUCCESS;
    }
}
