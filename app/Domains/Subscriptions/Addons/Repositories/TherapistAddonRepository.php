<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Addons\Repositories;

use App\Domains\Subscriptions\Addons\Enums\AddonStatus;
use App\Domains\Subscriptions\Addons\Interface\Repositories\ITherapistAddonRepository;
use App\Domains\Subscriptions\Addons\Models\TherapistAddon;
use App\Domains\Subscriptions\Enums\PaymentStatus;

final class TherapistAddonRepository implements ITherapistAddonRepository
{
    public function create(array $data): TherapistAddon
    {
        return TherapistAddon::query()->create($data);
    }

    public function update(TherapistAddon $addon, array $data): TherapistAddon
    {
        $addon->update($data);

        return $addon->refresh();
    }

    public function findLatestForTherapistAndKey(int $therapistUserId, string $addonKey): ?TherapistAddon
    {
        return TherapistAddon::query()
            ->where('therapist_id', $therapistUserId)
            ->whereHas('catalog', static fn ($query) => $query->where('addon_key', $addonKey))
            ->latest('id')
            ->first();
    }

    public function findActiveForTherapistAndKey(int $therapistUserId, string $addonKey): ?TherapistAddon
    {
        return TherapistAddon::query()
            ->where('therapist_id', $therapistUserId)
            ->where('status', AddonStatus::Active)
            ->where('current_period_ends_at', '>', now())
            ->whereHas('catalog', static fn ($query) => $query->where('addon_key', $addonKey))
            ->latest('id')
            ->first();
    }

    public function findActivePaidForTherapistAndKey(int $therapistUserId, string $addonKey): ?TherapistAddon
    {
        return TherapistAddon::query()
            ->where('therapist_id', $therapistUserId)
            ->where('status', AddonStatus::Active)
            ->where('current_period_ends_at', '>', now())
            ->whereHas('catalog', static fn ($query) => $query->where('addon_key', $addonKey))
            ->whereHas('payments', static fn ($query) => $query->where('status', PaymentStatus::Paid))
            ->latest('id')
            ->first();
    }

    public function iterateActiveDueForProcessing(): iterable
    {
        return TherapistAddon::query()
            ->where('status', AddonStatus::Active)
            ->where('current_period_ends_at', '<=', now())
            ->with(['catalog', 'payments'])
            ->orderBy('id')
            ->cursor();
    }

    public function iterateActiveExpiringOnDate(string $date): iterable
    {
        return TherapistAddon::query()
            ->where('status', AddonStatus::Active)
            ->whereDate('current_period_ends_at', $date)
            ->with(['catalog', 'therapist'])
            ->orderBy('id')
            ->cursor();
    }
}
