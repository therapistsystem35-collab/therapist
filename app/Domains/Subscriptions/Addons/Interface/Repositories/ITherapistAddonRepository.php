<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Addons\Interface\Repositories;

use App\Domains\Subscriptions\Addons\Models\TherapistAddon;

interface ITherapistAddonRepository
{
    public function create(array $data): TherapistAddon;

    public function update(TherapistAddon $addon, array $data): TherapistAddon;

    public function findLatestForTherapistAndKey(int $therapistUserId, string $addonKey): ?TherapistAddon;

    public function findActiveForTherapistAndKey(int $therapistUserId, string $addonKey): ?TherapistAddon;

    public function findActivePaidForTherapistAndKey(int $therapistUserId, string $addonKey): ?TherapistAddon;

    /**
     * @return iterable<int, TherapistAddon>
     */
    public function iterateActiveDueForProcessing(): iterable;

    /**
     * @return iterable<int, TherapistAddon>
     */
    public function iterateActiveExpiringOnDate(string $date): iterable;
}
