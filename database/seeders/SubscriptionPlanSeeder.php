<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Subscriptions\Models\SubscriptionPlan;
use App\Domains\Subscriptions\Support\SubscriptionPlanFeatureCatalog;
use Illuminate\Database\Seeder;

class SubscriptionPlanSeeder extends Seeder
{
    public const DEFAULT_DEMO_THERAPIST_PLAN_NAME = 'Starter';

    public const DEFAULT_DEMO_THERAPIST_DURATION_MONTHS = 12;

    public const FREE_TRIAL_PLAN_NAME = 'Free Trial';

    public const FREE_TRIAL_DURATION_DAYS = 14;

    public const FREE_TRIAL_MAX_PATIENTS = 100;

    /**
     * Admin-assigned pilot plan: visible in admin assignment UI only. Small
     * patient cap, 1 GB (the admin form edits storage in whole GB), and the
     * locks in {@see SubscriptionPlanFeatureCatalog::freeTrialFeatures()} (no
     * WhatsApp automation, online booking or exports).
     *
     * @return array<string, mixed>
     */
    public static function freeTrialPlanDefinition(): array
    {
        return [
            'name' => self::FREE_TRIAL_PLAN_NAME,
            'price' => 0.00,
            'max_patients' => self::FREE_TRIAL_MAX_PATIENTS,
            'max_storage_mb' => 1024,
            'desc' => '14-day free pilot — admin-assigned only, one per therapist',
            'is_active' => true,
            'has_1_month' => false,
            'has_12_month' => false,
            'duration_days' => self::FREE_TRIAL_DURATION_DAYS,
            'is_free_trial' => true,
            'features' => SubscriptionPlanFeatureCatalog::freeTrialFeatures(),
        ];
    }

    /**
     * Creates the Free Trial plan when no plan has its name yet. Never updates
     * an existing one: the admin tunes the pilot's limits from the plans page,
     * and a re-run must not undo that.
     *
     * @return bool true when the plan was created
     */
    public static function createFreeTrialPlanIfMissing(): bool
    {
        $definition = self::freeTrialPlanDefinition();

        return SubscriptionPlan::query()->firstOrCreate(
            ['name' => $definition['name']],
            $definition,
        )->wasRecentlyCreated;
    }

    /**
     * Seed default subscription plans for local/demo environments.
     *
     * Idempotent: re-running updates Starter and Basic by name without
     * duplicating rows, and creates the Free Trial only when it is missing.
     */
    public function run(): void
    {
        self::createFreeTrialPlanIfMissing();

        $plans = [
            [
                'name' => 'Starter',
                'price' => 15.00,
                'max_patients' => 150,
                'max_storage_mb' => 1024,
                'desc' => 'Starter plan — up to 150 patients and 1 GB storage.',
                'is_active' => true,
                'has_1_month' => true,
                'has_12_month' => true,
                'is_free_trial' => false,
                'features' => SubscriptionPlanFeatureCatalog::starterFeatures(),
            ],
            [
                'name' => 'Basic',
                'price' => 30.00,
                'max_patients' => 500,
                'max_storage_mb' => 5120,
                'desc' => 'Basic plan — up to 500 patients and 5 GB storage.',
                'is_active' => true,
                'has_1_month' => true,
                'has_12_month' => true,
                'is_free_trial' => false,
                'features' => SubscriptionPlanFeatureCatalog::basicFeatures(),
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
