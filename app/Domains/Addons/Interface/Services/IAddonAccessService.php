<?php

declare(strict_types=1);

namespace App\Domains\Addons\Interface\Services;

interface IAddonAccessService
{
    public function hasActiveAddon(int $therapistUserId, string $addonKey): bool;
}
