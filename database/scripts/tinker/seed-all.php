<?php

declare(strict_types=1);

/**
 * Seed all physio demo domains separately (exercises, templates, appointments, income, analytics).
 *
 * Run:
 *   php artisan tinker database/scripts/tinker/seed-all.php
 *
 * Date window: 2026-01-01 → 2026-08-06
 */

require __DIR__.'/_bootstrap.php';

echo "Seeding all physio demo domains (".tinker_demo_date_range().")...\n\n";

$scripts = [
    'Exercises' => __DIR__.'/seed-exercises.php',
    'Templates' => __DIR__.'/seed-templates.php',
    'Appointments' => __DIR__.'/seed-appointments.php',
    'Income' => __DIR__.'/seed-income.php',
    'Analytics' => __DIR__.'/seed-analytics.php',
];

foreach ($scripts as $label => $path) {
    echo "── {$label} ──\n";
    require $path;
    echo "\n";
}

echo "All domains seeded. Login: physio@example.com / password\n";
