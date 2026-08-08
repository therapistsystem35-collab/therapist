<?php

declare(strict_types=1);

/**
 * Shared bootstrap for physio demo tinker scripts.
 *
 * Ensures canonical accounts + finance categories exist before domain seeders run.
 */

use App\Domains\Users\Models\User;
use Database\Seeders\AddonCatalogSeeder;
use Database\Seeders\DemoTherapistAccountSeeder;
use Database\Seeders\FullDemo\FullDemoScale;
use Database\Seeders\PatientSeeder;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Support\Facades\Artisan;

if (! function_exists('tinker_demo_date_range')) {
    function tinker_demo_date_range(): string
    {
        return FullDemoScale::DATE_START.' → '.FullDemoScale::DATE_END;
    }
}

if (! function_exists('tinker_ensure_demo_accounts')) {
    function tinker_ensure_demo_accounts(): void
    {
        if (User::query()->where('email', DemoTherapistAccountSeeder::DEMO_THERAPIST_EMAIL)->doesntExist()) {
            echo "Creating demo accounts...\n";
            (new SubscriptionPlanSeeder)->run();
            (new AddonCatalogSeeder)->run();
            (new DemoTherapistAccountSeeder)->run();
        }

        if (User::query()->where('email', PatientSeeder::DEMO_PATIENT_EMAIL)->doesntExist()) {
            (new PatientSeeder)->run();
        }

        Artisan::call('db:seed', [
            '--class' => \App\Domains\Finance\Database\Seeders\TransactionCategorySeeder::class,
            '--quiet' => true,
        ]);
    }
}

if (! function_exists('tinker_run_seeder')) {
    function tinker_run_seeder(string $class): void
    {
        Artisan::call('db:seed', ['--class' => $class]);
        $output = trim(Artisan::output());

        if ($output !== '') {
            echo $output."\n";
        }
    }
}
