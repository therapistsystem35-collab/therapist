<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Subscriptions\Models\SubscriptionPlan;
use Illuminate\Database\Seeder;

/**
 * VPS-safe seeder for the admin-only Free Trial plan.
 *
 * Upserts by unique plan name without touching other catalog rows (Epic, Starter, etc.).
 */
class FreeTrialPlanSeeder extends Seeder
{
    public function run(): void
    {
        $definition = SubscriptionPlanSeeder::freeTrialPlanDefinition();

        SubscriptionPlan::query()->updateOrCreate(
            ['name' => $definition['name']],
            $definition,
        );
    }
}
