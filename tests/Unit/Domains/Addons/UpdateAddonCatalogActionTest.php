<?php

declare(strict_types=1);

use App\Domains\Subscriptions\Addons\Actions\UpdateAddonCatalogAction;
use App\Domains\Subscriptions\Addons\DTO\UpdateAddonCatalogData;
use App\Domains\Subscriptions\Addons\Models\AddonCatalog;

it('updates addon catalog price and active flag', function (): void {
    $addon = AddonCatalog::query()->updateOrCreate(['addon_key' => 'sample'], [
        'name' => 'Sample Add-on',
        'price' => 10.00,
        'is_active' => true,
    ]);

    $updated = app(UpdateAddonCatalogAction::class)->execute(new UpdateAddonCatalogData(
        catalogId: (int) $addon->id,
        price: 22.50,
        isActive: false,
    ));

    expect((float) $updated->price)->toBe(22.5)
        ->and($updated->is_active)->toBeFalse();
});
