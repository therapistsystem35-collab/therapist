<?php

declare(strict_types=1);

use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('subscription_plans')
            ->where('name', SubscriptionPlanSeeder::FREE_TRIAL_PLAN_NAME)
            ->where('is_free_trial', true)
            ->update([
                'duration_days' => SubscriptionPlanSeeder::FREE_TRIAL_DURATION_DAYS,
                'desc' => '14-day free demo access — admin-assigned only',
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        DB::table('subscription_plans')
            ->where('name', SubscriptionPlanSeeder::FREE_TRIAL_PLAN_NAME)
            ->where('is_free_trial', true)
            ->where('duration_days', SubscriptionPlanSeeder::FREE_TRIAL_DURATION_DAYS)
            ->update([
                'duration_days' => 3,
                'desc' => '3-day free demo access — admin-assigned only',
                'updated_at' => now(),
            ]);
    }
};
