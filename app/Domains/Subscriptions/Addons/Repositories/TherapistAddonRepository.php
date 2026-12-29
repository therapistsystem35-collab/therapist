<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Addons\Repositories;

use App\Domains\Subscriptions\Addons\Enums\AddonStatus;
use App\Domains\Subscriptions\Addons\Models\TherapistAddon;
use Illuminate\Support\Facades\DB;

final class TherapistAddonRepository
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

    /**
     * Per therapist mutex for add-on purchases, released when the caller's transaction ends. A first
     * purchase has no row to lock yet, so this is a transaction level advisory lock (the same pattern
     * as BookingLockService). The key is built in SQL with the id bound.
     */
    public function lockPurchasesForTherapist(int $therapistUserId): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement("SELECT pg_advisory_xact_lock(hashtext('addon_purchase:' || ?::text))", [$therapistUserId]);
    }

    /**
     * Must be called inside a transaction; the row stays locked until it ends.
     */
    public function lockById(int $id): ?TherapistAddon
    {
        return TherapistAddon::query()->whereKey($id)->lockForUpdate()->with('catalog')->first();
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

    public function iterateActiveDueForProcessing(): iterable
    {
        return TherapistAddon::query()
            ->where('status', AddonStatus::Active)
            ->where('current_period_ends_at', '<=', now())
            ->with('catalog')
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
