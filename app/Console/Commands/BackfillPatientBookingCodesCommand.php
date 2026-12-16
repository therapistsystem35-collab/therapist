<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Patients\Actions\BackfillPatientBookingCodesAction;
use Illuminate\Console\Command;

/**
 * Fills the booking code of every patient file that has none (HUS-90). The migration that adds the column
 * runs it once; it can be run again at any time and never changes a code that exists. Prints counts only,
 * never a code.
 */
final class BackfillPatientBookingCodesCommand extends Command
{
    protected $signature = 'patients:backfill-booking-codes';

    protected $description = 'Give every patient file without a booking code a random one. Never changes an existing code.';

    public function handle(BackfillPatientBookingCodesAction $backfill): int
    {
        $filled = $backfill->execute();

        $this->info(sprintf('%d patient file(s) got a booking code.', $filled));

        return self::SUCCESS;
    }
}
