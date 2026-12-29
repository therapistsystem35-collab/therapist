<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * VPS-safe seeder for the admin-only Free Trial (pilot) plan.
 *
 * Create-only: when a plan named "Free Trial" already exists it is left exactly
 * as it is, so limits the admin changed are never overwritten. Touches no other
 * catalog row.
 */
class FreeTrialPlanSeeder extends Seeder
{
    public function run(): void
    {
        $created = SubscriptionPlanSeeder::createFreeTrialPlanIfMissing();

        $this->command?->info($created
            ? 'Created the "'.SubscriptionPlanSeeder::FREE_TRIAL_PLAN_NAME.'" plan.'
            : 'The "'.SubscriptionPlanSeeder::FREE_TRIAL_PLAN_NAME.'" plan already exists; left unchanged.');
    }
}
