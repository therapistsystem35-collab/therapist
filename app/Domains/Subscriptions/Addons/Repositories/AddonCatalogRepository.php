<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Addons\Repositories;

use App\Domains\Subscriptions\Addons\Interface\Repositories\IAddonCatalogRepository;
use App\Domains\Subscriptions\Addons\Models\AddonCatalog;
use Illuminate\Database\Eloquent\Collection;

final class AddonCatalogRepository implements IAddonCatalogRepository
{
    /**
     * @return Collection<int, AddonCatalog>
     */
    public function listAll(): Collection
    {
        return AddonCatalog::query()
            ->orderBy('name')
            ->get();
    }

    public function findById(int $catalogId): AddonCatalog
    {
        return AddonCatalog::query()->findOrFail($catalogId);
    }

    public function findByKey(string $addonKey): AddonCatalog
    {
        return AddonCatalog::query()
            ->where('addon_key', $addonKey)
            ->firstOrFail();
    }

    public function findActiveByKey(string $addonKey): ?AddonCatalog
    {
        return AddonCatalog::query()
            ->where('addon_key', $addonKey)
            ->where('is_active', true)
            ->first();
    }

    public function update(AddonCatalog $catalog, array $data): AddonCatalog
    {
        $catalog->update($data);

        return $catalog->refresh();
    }
}
