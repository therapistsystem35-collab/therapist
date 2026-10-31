<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Appointments\Services\AppointmentLinkCodeService;
use Illuminate\Console\Command;

final class PruneAppointmentLinkCodesCommand extends Command
{
    protected $signature = 'theralink:prune-appointment-link-codes';

    protected $description = 'Deletes WhatsApp map and contact link codes that expired (7 days after their appointment).';

    public function handle(AppointmentLinkCodeService $linkCodes): int
    {
        $deleted = $linkCodes->pruneExpired();

        $this->info("Deleted {$deleted} expired appointment link code(s).");

        return self::SUCCESS;
    }
}
