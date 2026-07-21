<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Rich demo dataset for all three panels — safe to re-run after DatabaseSeeder accounts exist.
 *
 * Covers exercises, templates, clinical records, finance, analytics volume,
 * admin storage/notifications, and subscription discounts.
 */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(DemoLibrarySeeder::class);
        $this->call(DemoClinicalSeeder::class);
        $this->call(DemoAnalyticsSeeder::class);
        $this->call(TransactionTestSeeder::class);
        $this->call(DemoAdminSeeder::class);
        $this->call(DemoAdminAnalyticsSeeder::class);
        $this->call(AdminNotificationTestSeeder::class);
    }
}
