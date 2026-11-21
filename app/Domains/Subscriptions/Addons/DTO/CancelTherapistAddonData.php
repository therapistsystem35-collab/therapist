<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Addons\DTO;

final readonly class CancelTherapistAddonData
{
    public function __construct(
        public int $therapistUserId,
        public string $addonKey,
    ) {}
}
