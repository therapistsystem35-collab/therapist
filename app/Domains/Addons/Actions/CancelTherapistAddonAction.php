<?php

declare(strict_types=1);

namespace App\Domains\Addons\Actions;

use App\Domains\Addons\DTO\CancelTherapistAddonData;
use App\Domains\Addons\Interface\Repositories\ITherapistAddonRepository;
use App\Domains\Addons\Models\TherapistAddon;
use DomainException;

final class CancelTherapistAddonAction
{
    public function __construct(
        private readonly ITherapistAddonRepository $therapistAddonRepository,
    ) {}

    public function execute(CancelTherapistAddonData $data): TherapistAddon
    {
        $addon = $this->therapistAddonRepository->findActiveForTherapistAndKey(
            $data->therapistUserId,
            $data->addonKey,
        );

        if ($addon === null) {
            throw new DomainException('No active add-on subscription found.');
        }

        if (! $addon->auto_renew || $addon->cancelled_at !== null) {
            throw new DomainException('This add-on is already cancelled.');
        }

        return $this->therapistAddonRepository->update($addon, [
            'auto_renew' => false,
            'cancelled_at' => now(),
        ]);
    }
}
