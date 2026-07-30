<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Addons\DTO;

final readonly class PurchaseTherapistAddonData
{
    public function __construct(
        public int $therapistUserId,
        public int $therapistProfileId,
        public string $addonKey,
        public int $activatedByUserId,
        public bool $markInitialPaymentPaid = false,
    ) {}
}
