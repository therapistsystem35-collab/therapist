<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domains\Appointments\Actions\BackfillReminderMessageLogAction;
use App\Domains\Automation\Actions\BackfillOutboundMessageLogAction;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Dry run by default: reports what it would insert and writes nothing. --execute inserts. Two
 * passes, both insert only, both safe to run again:
 *  1. outbound_messages, the log the WhatsApp Messages page reads, from the reminder log, the send
 *     audits and the subscription expiry deliveries (BackfillOutboundMessageLogAction);
 *  2. appointment_reminder_messages, the reminder detail the page joins on, from outbound_messages
 *     and the reminder audits (BackfillReminderMessageLogAction).
 * Never updates or deletes an existing row, and never inserts a send from before the first Meta row.
 */
final class WhatsAppBackfillLogCommand extends Command
{
    protected $signature = 'whatsapp:backfill-log
        {--from=2026-11-01 : first day (Y-m-d, app timezone)}
        {--to= : last day (Y-m-d, app timezone), default today}
        {--dry-run : report only; the default when --execute is not given}
        {--execute : insert the rows; without it nothing is written}';

    protected $description = 'Adds Meta-era WhatsApp sends missing from the message log (insert only, dry run by default).';

    /** Sources of pass 1, into outbound_messages. */
    private const array LOG_SOURCES = [
        BackfillOutboundMessageLogAction::SOURCE_REMINDER_LOG => 'Reminder log',
        BackfillOutboundMessageLogAction::SOURCE_AUDIT => 'Send audits',
        BackfillOutboundMessageLogAction::SOURCE_SUBSCRIPTION_EXPIRY => 'Subscription expiry deliveries',
    ];

    /** Sources of pass 2, into appointment_reminder_messages. */
    private const array REMINDER_SOURCES = [
        'outbound' => 'Meta outbound log',
        'audit' => 'Reminder audits',
    ];

    public function handle(BackfillOutboundMessageLogAction $outbound, BackfillReminderMessageLogAction $reminders): int
    {
        if ($this->option('execute') && $this->option('dry-run')) {
            $this->error('Pass --dry-run or --execute, not both.');

            return self::INVALID;
        }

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

        $log = $outbound->execute($from, $to, $write);

        if ($log->metaCutover === null) {
            $this->warn('No Meta row in outbound_messages yet: nothing before the Meta cutover is ever inserted, so there is nothing to backfill.');

            return self::SUCCESS;
        }

        $this->line('Meta cutover (first Meta row): '.$log->metaCutover->setTimezone($zone)->toDateTimeString().'. Nothing earlier is read.');

        $this->newLine();
        $this->line('<options=bold>1. outbound_messages (WhatsApp Messages page)</>');
        $this->table(['Source', 'Read', 'Already logged'], $this->sourceRows($log->seen, $log->covered));
        $this->table(['Source', 'Status', $write ? 'Inserted' : 'Would insert'], $this->plannedRows($log->planned, self::LOG_SOURCES));
        $this->line("Twilio reminder audits skipped: {$log->skippedTwilio}. Orphan webhook events ".($write ? 'applied' : 'waiting').": {$log->orphanEvents}.");

        if ($write) {
            $this->info("Inserted {$log->inserted} row(s); {$log->skippedExisting} were already in the log.");
        } else {
            $this->info("Would insert {$log->plannedTotal()} row(s).");
        }

        $detail = $reminders->execute($from, $to, $write, $log->metaCutover);

        $this->newLine();
        $this->line('<options=bold>2. appointment_reminder_messages (reminder detail)</>');
        $this->table(['Source', 'Read', 'Already logged'], [
            [self::REMINDER_SOURCES['outbound'], $detail->outboundSeen, '-'],
            [self::REMINDER_SOURCES['audit'], $detail->auditsSeen, '-'],
        ]);
        $this->line("Skipped {$detail->skippedCovered} source row(s) already in the reminder log.");
        $this->table(['Source', 'Status', $write ? 'Inserted' : 'Would insert'], $this->plannedRows($detail->planned, self::REMINDER_SOURCES));

        if ($write) {
            $this->info("Inserted {$detail->inserted} row(s); {$detail->skippedExisting} were already in the log.");
        } else {
            $this->info("Would insert {$detail->plannedTotal()} row(s). Run again with --execute to insert them.");
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<string, int>  $seen
     * @param  array<string, int>  $covered
     * @return list<array{0: string, 1: int, 2: int}>
     */
    private function sourceRows(array $seen, array $covered): array
    {
        $rows = [];

        foreach (self::LOG_SOURCES as $source => $label) {
            $rows[] = [$label, $seen[$source] ?? 0, $covered[$source] ?? 0];
        }

        return $rows;
    }

    /**
     * @param  array<string, array<string, int>>  $planned
     * @param  array<string, string>  $labels
     * @return list<array{0: string, 1: string, 2: int}>
     */
    private function plannedRows(array $planned, array $labels): array
    {
        $rows = [];

        foreach ($planned as $source => $statuses) {
            ksort($statuses);

            foreach ($statuses as $status => $count) {
                $rows[] = [$labels[$source] ?? $source, $status, $count];
            }
        }

        return $rows !== [] ? $rows : [['(none)', '-', 0]];
    }
}
