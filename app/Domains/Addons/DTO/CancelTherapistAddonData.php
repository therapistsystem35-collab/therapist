<?php

declare(strict_types=1);

namespace App\Domains\Addons\DTO;

final readonly class CancelTherapistAddonData
{
    public function __construct(
        public int $therapistUserId,
        public string $addonKey,
    ) {}
}
