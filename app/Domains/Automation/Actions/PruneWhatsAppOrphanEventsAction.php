<?php

declare(strict_types=1);

namespace App\Domains\Automation\Actions;

use App\Domains\Automation\Interface\Repositories\IWhatsAppOrphanEventRepository;
use Carbon\CarbonImmutable;

/**
 * Clears the raw Meta object of orphan webhook events after the same raw_payload_retention_days as
 * the reminder log (config/whatsapp_reminder_log.php). The events themselves are kept, so a row
 * inserted later still takes them. Returns how many events lost their raw object.
 */
final class PruneWhatsAppOrphanEventsAction
{
    public function __construct(private readonly IWhatsAppOrphanEventRepository $orphans) {}

    public function execute(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();

        return $this->orphans->clearRawPayloadsBefore(
            $now->subDays(max(1, (int) config('whatsapp_reminder_log.raw_payload_retention_days'))),
        );
    }
}
