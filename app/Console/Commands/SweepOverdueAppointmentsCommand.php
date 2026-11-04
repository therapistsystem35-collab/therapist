<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Appointments\Actions\SweepOverdueAppointmentsAction;
use Illuminate\Console\Command;

final class SweepOverdueAppointmentsCommand extends Command
{
    protected $signature = 'theralink:sweep-overdue-appointments
        {--report : Only print how many Scheduled appointments ended before the cutoff. Writes nothing.}';

    protected $description = 'Completes Scheduled appointments whose end time passed after the cutoff and whose auto close job never ran.';

    public function __construct(
        private readonly SweepOverdueAppointmentsAction $sweep,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $cutoff = SweepOverdueAppointmentsAction::cutoff()->toIso8601String();

        if ((bool) $this->option('report')) {
            $this->info(sprintf(
                'Scheduled appointments that ended before the cutoff (%s), left untouched: %d.',
                $cutoff,
                $this->sweep->countEndedBeforeCutoff(),
            ));

            return self::SUCCESS;
        }

        $this->info(sprintf('Overdue appointments completed (cutoff %s): %d.', $cutoff, $this->sweep->execute()));

        return self::SUCCESS;
    }
}
