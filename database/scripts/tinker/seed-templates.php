<?php

declare(strict_types=1);

/**
 * Seed template library demo data (system + physio custom templates).
 *
 * Run:
 *   php artisan tinker database/scripts/tinker/seed-templates.php
 *
 * Form entries with filled dates live in the clinical seeder (Jan → Aug 2026).
 */

require __DIR__.'/_bootstrap.php';

echo 'Seeding templates ('.tinker_demo_date_range().")...\n";

tinker_ensure_demo_accounts();

tinker_run_seeder(\Database\Seeders\PhysicalExamTemplateSeeder::class);
tinker_run_seeder(\Database\Seeders\DemoLibrarySeeder::class);

echo "Done. View at /physio-dashboard/templates (physio@example.com / password)\n";
