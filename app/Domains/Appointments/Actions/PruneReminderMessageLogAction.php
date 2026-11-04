<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\DTO\ReminderMessageLogPruneResult;
use App\Domains\Appointments\Interface\Repositories\IAppointmentLinkClickRepository;
use App\Domains\Appointments\Interface\Repositories\IAppointmentReminderMessageRepository;
use Carbon\CarbonImmutable;

/**
 * Retention for the WhatsApp Reminders log (config/whatsapp_reminder_log.php): the raw Meta objects
 * go after raw_payload_retention_days, the rows, their timelines and the link clicks after
 * retention_days. Touches the three log tables only.
 */
final class PruneReminderMessageLogAction
{
    public function __construct(
        private readonly IAppointmentReminderMessageRepository $messages,
        private readonly IAppointmentLinkClickRepository $clicks,
    ) {}

    public function execute(?CarbonImmutable $now = null): ReminderMessageLogPruneResult
    {
        $now ??= CarbonImmutable::now();
        $rowCutoff = $now->subDays(max(1, (int) config('whatsapp_reminder_log.retention_days')));
        $rawCutoff = $now->subDays(max(1, (int) config('whatsapp_reminder_log.raw_payload_retention_days')));

        return new ReminderMessageLogPruneResult(
            rawCleared: $this->messages->clearRawPayloadsBefore($rawCutoff),
            messagesDeleted: $this->messages->deleteMessagesBefore($rowCutoff),
            clicksDeleted: $this->clicks->deleteBefore($rowCutoff),
        );
    }
}
