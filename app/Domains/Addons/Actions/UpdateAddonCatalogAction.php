<?php

declare(strict_types=1);

namespace App\Domains\Addons\Actions;

use App\Domains\Addons\DTO\UpdateAddonCatalogData;
use App\Domains\Addons\Interface\Repositories\IAddonCatalogRepository;
use App\Domains\Addons\Models\AddonCatalog;

final class UpdateAddonCatalogAction
{
    public function __construct(
        private readonly IAddonCatalogRepository $catalogRepository,
    ) {}

    public function execute(UpdateAddonCatalogData $data): AddonCatalog
    {
        $catalog = $this->catalogRepository->findById($data->catalogId);

        return $this->catalogRepository->update($catalog, [
            'price' => $data->price,
            'is_active' => $data->isActive,
        ]);
    }
}
