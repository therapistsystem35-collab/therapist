<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Rich demo dataset for all three panels — safe to re-run after DatabaseSeeder accounts exist.
 *
 * Physio window: 2026-01-01 → 2026-08-06 (patients, cases, sessions, appointments, finance
 * are spread across months — not clustered in the same weeks).
 *
 * Physio pages for physio@example.com are seeded via {@see PhysioPanelDemoSeeder}.
 * Admin panel content follows (storage/notifications/analytics).
 */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(PhysioPanelDemoSeeder::class);
        $this->call(DemoAdminSeeder::class);
        $this->call(DemoAdminAnalyticsSeeder::class);
        $this->call(AdminNotificationTestSeeder::class);
    }
}
