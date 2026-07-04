<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Subscriptions\Models\SubscriptionPlan;
use Illuminate\Database\Seeder;

class SubscriptionPlanSeeder extends Seeder
{
    public const DEFAULT_DEMO_THERAPIST_PLAN_NAME = 'Starter';

    public const DEFAULT_DEMO_THERAPIST_DURATION_MONTHS = 1;
    /**
     * Seed default subscription plans for local/demo environments.
     *
     * Idempotent: re-running updates plans by name without duplicating rows.
     */
    public function run(): void
    {
        $plans = [
            [
                'name' => 'Starter',
                'price' => 15.00,
                'max_patients' => 100,
                'max_storage_mb' => 1023,
                'desc' => 'fewafwa',
                'is_active' => true,
                'has_1_month' => true,
                'has_3_month' => true,
                'has_6_month' => true,
                'has_12_month' => true,
            ],
            [
                'name' => 'epic',
                'price' => 30.00,
                'max_patients' => 100,
                'max_storage_mb' => 3000,
                'desc' => null,
                'is_active' => true,
                'has_1_month' => true,
                'has_3_month' => true,
                'has_6_month' => false,
                'has_12_month' => true,
            ],
            [
                'name' => 'trail',
                'price' => 0.00,
                'max_patients' => 100,
                'max_storage_mb' => 1024,
                'desc' => 'vv',
                'is_active' => true,
                'has_1_month' => true,
                'has_3_month' => false,
                'has_6_month' => false,
                'has_12_month' => false,
            ],
        ];

        foreach ($plans as $plan) {
            SubscriptionPlan::query()->updateOrCreate(
                ['name' => $plan['name']],
                $plan,
            );
        }
    }
}
