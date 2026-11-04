<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Appointments\Actions\PruneReminderMessageLogAction;
use Illuminate\Console\Command;

final class PruneWhatsAppReminderLogCommand extends Command
{
    protected $signature = 'theralink:prune-whatsapp-reminder-log';

    protected $description = 'Applies the WhatsApp Reminders log retention: clears old raw Meta payloads, deletes old reminders and link clicks.';

    public function handle(PruneReminderMessageLogAction $prune): int
    {
        $result = $prune->execute();

        $this->info("Cleared raw data on {$result->rawCleared} event(s), deleted {$result->messagesDeleted} reminder(s) and {$result->clicksDeleted} link click(s).");

        return self::SUCCESS;
    }
}
