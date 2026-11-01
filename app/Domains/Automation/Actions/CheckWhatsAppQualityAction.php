<?php

declare(strict_types=1);

namespace App\Domains\Automation\Actions;

use App\Domains\Automation\Exceptions\MetaWhatsAppApiException;
use App\Domains\Automation\Interface\Clients\IMetaWhatsAppClient;
use App\Domains\Automation\Services\WhatsAppAdminAlertService;
use App\Domains\Automation\Support\WhatsAppProvider;
use App\Domains\Notifications\Enums\System\SystemNotificationType;
use App\Domains\Settings\Services\AdminSettingService;

/**
 * Reads the sender's quality rating from Graph (read only), stores it, and alerts the admin when it
 * drops: GREEN to YELLOW, GREEN to RED, YELLOW to RED. Does nothing unless the provider is meta.
 */
final class CheckWhatsAppQualityAction
{
    /** Higher is better. UNKNOWN and anything else is not ranked and never alerts. */
    private const array RANK = ['GREEN' => 3, 'YELLOW' => 2, 'RED' => 1];

    public function __construct(
        private readonly IMetaWhatsAppClient $client,
        private readonly AdminSettingService $adminSettingService,
        private readonly WhatsAppAdminAlertService $alerts,
    ) {}

    /**
     * The rating Graph returned, or null when the provider is not meta or Graph returned none.
     *
     * @throws MetaWhatsAppApiException
     */
    public function execute(): ?string
    {
        if (! WhatsAppProvider::isMeta()) {
            return null;
        }

        $rating = $this->client->phoneNumberQuality();

        if ($rating === null) {
            return null;
        }

        $previous = $this->adminSettingService->whatsAppQualityRating();
        $this->adminSettingService->recordWhatsAppQualityRating($rating);

        if ($previous !== null && $this->dropped($previous, $rating)) {
            $this->alerts->raise(SystemNotificationType::WHATSAPP_QUALITY_DROPPED, ['from' => $previous, 'to' => $rating]);
        }

        return $rating;
    }

    private function dropped(string $from, string $to): bool
    {
        $fromRank = self::RANK[$from] ?? null;
        $toRank = self::RANK[$to] ?? null;

        return $fromRank !== null && $toRank !== null && $toRank < $fromRank;
    }
}
