<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Analytics\Admin\Actions\PruneUserActivityHoursAction;
use App\Domains\Notifications\Actions\PruneOldNotificationsAction;
use Illuminate\Console\Command;

/**
 * Daily retention for the two tables that only ever grow: the notification inbox and the hourly activity
 * behind the admin usage heatmap. Audit logs and daily activity are deliberately kept whole.
 */
final class PruneActivityAndNotificationsCommand extends Command
{
    protected $signature = 'theralink:prune-activity-and-notifications';

    protected $description = 'Delete old notifications (read > 6 months, any > 12 months, expired export links) and hourly activity older than 13 months';

    public function handle(PruneOldNotificationsAction $notifications, PruneUserActivityHoursAction $activityHours): int
    {
        $deleted = $notifications->execute();
        $hours = $activityHours->execute();

        $this->info(sprintf(
            'Deleted notifications: %d expired export link(s), %d read older than %d months, %d older than %d months. Deleted %d hourly activity row(s) older than %d months.',
            $deleted['expired_exports'],
            $deleted['read'],
            PruneOldNotificationsAction::READ_KEEP_MONTHS,
            $deleted['old'],
            PruneOldNotificationsAction::ALL_KEEP_MONTHS,
            $hours,
            PruneUserActivityHoursAction::KEEP_MONTHS,
        ));

        return self::SUCCESS;
    }
}
