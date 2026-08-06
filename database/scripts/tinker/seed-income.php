<?php

declare(strict_types=1);

/**
 * Seed income statement transactions for physio@example.com (Jan 1 → Aug 6 2026).
 *
 * Run:
 *   php artisan tinker database/scripts/tinker/seed-income.php
 *
 * Replaces existing transactions for the demo therapist each run.
 */

require __DIR__.'/_bootstrap.php';

echo 'Seeding income ('.tinker_demo_date_range().")...\n";

tinker_ensure_demo_accounts();
tinker_run_seeder(\Database\Seeders\TransactionTestSeeder::class);

echo "Done. View at /physio-dashboard/income-statement (physio@example.com / password)\n";
