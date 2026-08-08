<?php

declare(strict_types=1);

/**
 * Seed appointment calendar demo data spread Jan 1 → Aug 6 2026.
 *
 * Run:
 *   php artisan tinker database/scripts/tinker/seed-appointments.php
 *
 * Idempotent — skips patient1 if appointments already exist.
 * Also seeds analytics-patient appointments when analytics seeder has not run yet.
 */

require __DIR__.'/_bootstrap.php';

echo 'Seeding appointments ('.tinker_demo_date_range().")...\n";

tinker_ensure_demo_accounts();
tinker_run_seeder(\Database\Seeders\DemoLibrarySeeder::class);
tinker_run_seeder(\Database\Seeders\DemoClinicalSeeder::class);
tinker_run_seeder(\Database\Seeders\DemoAnalyticsSeeder::class);

echo "Done. View at /physio-dashboard/appointments (physio@example.com / password)\n";
