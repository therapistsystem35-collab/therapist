<?php

declare(strict_types=1);

/**
 * Seed exercise library demo data for physio@example.com.
 *
 * Run:
 *   php artisan tinker database/scripts/tinker/seed-exercises.php
 *
 * Window: 2026-01-01 → 2026-08-06 (exercises are timeless; sessions use the window).
 */

require __DIR__.'/_bootstrap.php';

echo 'Seeding exercises ('.tinker_demo_date_range().")...\n";

tinker_ensure_demo_accounts();
tinker_run_seeder(\Database\Seeders\DemoLibrarySeeder::class);

echo "Done. View at /physio-dashboard/exercises (physio@example.com / password)\n";
