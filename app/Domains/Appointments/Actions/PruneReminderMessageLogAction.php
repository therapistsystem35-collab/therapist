<?php

declare(strict_types=1);

namespace App\Domains\Appointments\Actions;

use App\Domains\Appointments\DTO\ReminderMessageLogPruneResult;
use App\Domains\Appointments\Interface\Repositories\IAppointmentLinkClickRepository;
use App\Domains\Appointments\Interface\Repositories\IAppointmentReminderMessageRepository;
use Carbon\CarbonImmutable;

/**
 * Retention for the WhatsApp Reminders log (config/whatsapp_reminder_log.php): the raw Meta objects
 * on reminder timelines go after raw_payload_retention_days, link clicks after
 * click_retention_days. Reminder rows and their timelines are kept.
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
        $clickCutoff = $now->subDays(max(1, (int) config('whatsapp_reminder_log.click_retention_days')));
        $rawCutoff = $now->subDays(max(1, (int) config('whatsapp_reminder_log.raw_payload_retention_days')));

        return new ReminderMessageLogPruneResult(
            rawCleared: $this->messages->clearRawPayloadsBefore($rawCutoff),
            clicksDeleted: $this->clicks->deleteBefore($clickCutoff),
        );
    }
}
