<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Appointments\Actions\PruneReminderMessageLogAction;
use App\Domains\Automation\Actions\PruneWhatsAppOrphanEventsAction;
use Illuminate\Console\Command;

final class PruneWhatsAppReminderLogCommand extends Command
{
    protected $signature = 'theralink:prune-whatsapp-reminder-log';

    protected $description = 'Applies the WhatsApp message log retention: clears old raw Meta payloads and deletes old link clicks. Reminder rows are kept.';

    public function handle(PruneReminderMessageLogAction $prune, PruneWhatsAppOrphanEventsAction $orphans): int
    {
        $result = $prune->execute();
        $orphanRawCleared = $orphans->execute();

        $this->info("Cleared raw data on {$result->rawCleared} reminder event(s) and {$orphanRawCleared} orphan event(s), deleted {$result->clicksDeleted} link click(s).");

        return self::SUCCESS;
    }
}
