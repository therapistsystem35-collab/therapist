<?php

declare(strict_types=1);

/**
 * Seed analytics volume: patients, cases, sessions, appointments (Jan 1 → Aug 6 2026).
 *
 * Run:
 *   php artisan tinker database/scripts/tinker/seed-analytics.php
 *
 * Does not modify patient1@example.com (owned by DemoClinicalSeeder).
 */

require __DIR__.'/_bootstrap.php';

echo 'Seeding analytics ('.tinker_demo_date_range().")...\n";

tinker_ensure_demo_accounts();
tinker_run_seeder(\Database\Seeders\DemoLibrarySeeder::class);
tinker_run_seeder(\Database\Seeders\DemoAnalyticsSeeder::class);

echo "Done. View at /physio-dashboard/analysis (physio@example.com / password)\n";
