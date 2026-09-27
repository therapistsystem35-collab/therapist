<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Addons\Services;

use App\Domains\Subscriptions\Addons\Interface\Repositories\ITherapistAddonRepository;
use App\Domains\Subscriptions\Addons\Interface\Services\IAddonAccessService;

final class AddonAccessService implements IAddonAccessService
{
    public function __construct(
        private readonly ITherapistAddonRepository $therapistAddonRepository,
    ) {}

    public function hasActiveAddon(int $therapistUserId, string $addonKey): bool
    {
        return $this->therapistAddonRepository
            ->findActiveForTherapistAndKey($therapistUserId, $addonKey) !== null;
    }
}
