<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Seed demo data for the Analytics page (/physio-dashboard/analysis).
 *
 * Requires physio@example.com (run DatabaseSeeder first).
 *
 * Usage:
 *   php artisan db:seed --class=AnalyticsSeeder
 *
 * Override volume via env:
 *   ANALYTICS_SEED_PATIENTS=100 ANALYTICS_SEED_EXERCISES=50 php artisan db:seed --class=AnalyticsSeeder
 *
 * Full stress dataset (1000 patients):
 *   php artisan db:seed --class=AnalyticsTestSeeder
 */
class AnalyticsSeeder extends Seeder
{
    public function run(): void
    {
        $this->callWith(AnalyticsTestSeeder::class, [
            'totalPatients'  => (int) env('ANALYTICS_SEED_PATIENTS', 50),
            'totalExercises' => (int) env('ANALYTICS_SEED_EXERCISES', 30),
        ]);
    }
}
