<?php

declare(strict_types=1);

namespace App\Domains\Subscriptions\Addons\Interface\Repositories;

use App\Domains\Subscriptions\Addons\Models\AddonCatalog;
use Illuminate\Database\Eloquent\Collection;

interface IAddonCatalogRepository
{
    /**
     * @return Collection<int, AddonCatalog>
     */
    public function listAll(): Collection;

    public function findById(int $catalogId): AddonCatalog;

    public function findByKey(string $addonKey): AddonCatalog;

    public function findActiveByKey(string $addonKey): ?AddonCatalog;

    public function update(AddonCatalog $catalog, array $data): AddonCatalog;
}
