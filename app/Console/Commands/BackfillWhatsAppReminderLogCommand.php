<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Appointments\Actions\BackfillReminderMessageLogAction;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Dry run by default: reports what it would insert into the WhatsApp Reminders log and writes
 * nothing. --execute inserts. Reads outbound_messages and audit_logs without changing them, never
 * updates an existing row, and is safe to run again.
 */
final class BackfillWhatsAppReminderLogCommand extends Command
{
    protected $signature = 'theralink:backfill-whatsapp-reminder-log
        {--from=2026-11-01 : first day (Y-m-d, app timezone)}
        {--to= : last day (Y-m-d, app timezone), default today}
        {--execute : insert the rows; without it nothing is written}';

    protected $description = 'Adds reminders sent before detailed logging to the WhatsApp Reminders log (insert only, dry run by default).';

    public function handle(BackfillReminderMessageLogAction $backfill): int
    {
        $zone = (string) config('app.timezone');

        try {
            $from = CarbonImmutable::createFromFormat('!Y-m-d', (string) $this->option('from'), $zone)->startOfDay();
            $to = $this->option('to') !== null
                ? CarbonImmutable::createFromFormat('!Y-m-d', (string) $this->option('to'), $zone)->endOfDay()
                : CarbonImmutable::now($zone)->endOfDay();
        } catch (\Throwable) {
            $this->error('Use Y-m-d for --from and --to.');

            return self::INVALID;
        }

        $write = (bool) $this->option('execute');
        $this->info(($write ? 'Backfilling' : 'Dry run, nothing is written:').' '.$from->toDateString().' to '.$to->toDateString().' ('.$zone.')');

        $result = $backfill->execute($from, $to, $write);

        $rows = [];

        foreach ($result->planned as $source => $statuses) {
            foreach ($statuses as $status => $count) {
                $rows[] = [$source === 'outbound' ? 'Meta outbound log' : 'Reminder audit', $status, $count];
            }
        }

        $this->line("Read {$result->outboundSeen} Meta reminder row(s) from outbound_messages and {$result->auditsSeen} reminder audit row(s).");
        $this->line("Skipped {$result->skippedCovered} source row(s) already in the log.");

        if ($rows !== []) {
            $this->table(['Source', 'Status', $write ? 'Inserted' : 'Would insert'], $rows);
        }

        if ($write) {
            $this->info("Inserted {$result->inserted} row(s); {$result->skippedExisting} were already in the log.");
        } else {
            $this->info("Would insert {$result->plannedTotal()} row(s). Run again with --execute to insert them.");
        }

        return self::SUCCESS;
    }
}
