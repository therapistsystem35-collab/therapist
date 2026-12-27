<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\SubscriptionPlans;

use App\Core\Support\EncryptedId;
use App\Domains\Subscriptions\Addons\Models\AddonCatalog;
use App\Domains\Subscriptions\Presenters\SubscriptionPlanLabels;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** An add-on therapists can buy. */
#[MapOutputName(SnakeCaseMapper::class)]
final class AddonCatalogData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public string $addonKey,
        public bool $isActive,
        public string $price,
        public string $priceLabel,
    ) {}

    public static function forAddon(AddonCatalog $addon): self
    {
        return new self(
            id: EncryptedId::encode((int) $addon->id),
            name: (string) $addon->name,
            addonKey: (string) $addon->addon_key,
            isActive: (bool) $addon->is_active,
            price: (string) $addon->price,
            priceLabel: SubscriptionPlanLabels::money((float) $addon->price),
        );
    }
}
