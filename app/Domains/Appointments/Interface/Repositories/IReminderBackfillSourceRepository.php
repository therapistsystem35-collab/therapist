<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Interface\Repositories;

use App\Core\Audit\Models\AuditLog;
use App\Domains\Automation\Models\OutboundMessage;
use Carbon\CarbonInterface;

/**
 * Read only: where reminders sent before the WhatsApp Reminders log left a trace. Nothing here
 * writes; the backfill only inserts into the log's own table.
 */
interface IReminderBackfillSourceRepository
{
    /**
     * Reminder rows of the outbound log, oldest first.
     *
     * @return iterable<int, OutboundMessage>
     */
    public function reminderOutboundMessages(CarbonInterface $from, CarbonInterface $to): iterable;

    /**
     * reminder.sent and reminder.failed_final audit rows, oldest first.
     *
     * @return iterable<int, AuditLog>
     */
    public function reminderAudits(CarbonInterface $from, CarbonInterface $to): iterable;

    /** The reminder.sent audit row for this appointment closest to $at, within $seconds. */
    public function sentAuditNear(int $appointmentId, CarbonInterface $at, int $seconds): ?AuditLog;

    /** A Twilio reminder row of this therapist and template within $seconds of $at. */
    public function twilioOutboundNear(int $therapistId, string $templateKey, CarbonInterface $at, int $seconds): ?OutboundMessage;
}
