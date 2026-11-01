<?php

declare(strict_types=1);

namespace App\Domains\Automation\Actions;

use App\Domains\Automation\Jobs\CheckWhatsAppQualityJob;
use App\Domains\Automation\Services\WhatsAppAdminAlertService;
use App\Domains\Automation\Support\WhatsAppMessagingLimit;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Settings\Services\AdminSettingService;

/**
 * An account-level webhook change for TheraLink's WhatsApp Business Account.
 *
 *  - phone_number_quality_update: stores the messaging limit Meta reports, alerts the admin when
 *    it changed, and polls the quality rating (the payload carries no GREEN/YELLOW/RED).
 *  - account_update: alerts the admin with the event name.
 *
 * Safe to repeat: an unchanged limit raises nothing, and the same account event is alerted once
 * per hour so a retried webhook job does not alert twice.
 */
final class HandleWhatsAppAccountEventAction
{
    public const string FIELD_QUALITY = 'phone_number_quality_update';

    public const string FIELD_ACCOUNT = 'account_update';

    private const int ACCOUNT_ALERT_DEDUPE_SECONDS = 3600;

    public function __construct(
        private readonly AdminSettingService $adminSettingService,
        private readonly WhatsAppAdminAlertService $alerts,
    ) {}

    /**
     * @param  array{field: string, event: string, current_limit: ?string, max_daily_conversations_per_business: ?string}  $event
     */
    public function execute(array $event): void
    {
        match ($event['field']) {
            self::FIELD_QUALITY => $this->qualityUpdate($event),
            self::FIELD_ACCOUNT => $this->accountUpdate($event),
            default => null,
        };
    }

    /**
     * @param  array{field: string, event: string, current_limit: ?string, max_daily_conversations_per_business: ?string}  $event
     */
    private function qualityUpdate(array $event): void
    {
        $raw = $event['max_daily_conversations_per_business'] ?? $event['current_limit'];

        if ($raw !== null) {
            $this->applyLimit($raw);
        }

        CheckWhatsAppQualityJob::dispatch();
    }

    private function applyLimit(string $raw): void
    {
        $unlimited = WhatsAppMessagingLimit::isUnlimited($raw);
        $limit = $unlimited ? null : WhatsAppMessagingLimit::parse($raw);

        if (! $unlimited && $limit === null) {
            return;
        }

        $previous = $this->adminSettingService->whatsAppMessagingLimit();
        $this->adminSettingService->recordWhatsAppMessagingLimit($limit);

        if ($previous === $limit) {
            return;
        }

        $this->alerts->raise(SystemNotificationType::WHATSAPP_LIMIT_CHANGED, [
            'from' => $previous !== null ? (string) $previous : 'not reported',
            'to' => $limit !== null ? (string) $limit : 'unlimited',
        ]);
    }

    /**
     * @param  array{field: string, event: string, current_limit: ?string, max_daily_conversations_per_business: ?string}  $event
     */
    private function accountUpdate(array $event): void
    {
        $name = $event['event'] !== '' ? $event['event'] : 'UNKNOWN';

        $this->alerts->raise(
            SystemNotificationType::WHATSAPP_ACCOUNT_UPDATE,
            ['event' => $name],
            'account_update:'.$name,
            self::ACCOUNT_ALERT_DEDUPE_SECONDS,
        );
    }
}
