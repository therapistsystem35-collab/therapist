<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Subscriptions\Addons\Models\AddonCatalog;
use Illuminate\Database\Seeder;

final class AddonCatalogSeeder extends Seeder
{
    public function run(): void
    {
        AddonCatalog::query()->updateOrCreate(
            ['addon_key' => 'ai'],
            [
                'name' => 'AI Assistant',
                'price' => 15.00,
                'is_active' => true,
            ],
        );
    }
}
