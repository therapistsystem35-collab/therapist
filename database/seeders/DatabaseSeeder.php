<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\CompanyExpenses\Database\Seeders\ExpenseCategorySeeder;
use App\Domains\Finance\Database\Seeders\TransactionCategorySeeder;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed canonical demo accounts — safe to re-run (idempotent).
     *
     * password for all accounts: "password"
     *
     * admin@example.com … admin3@example.com → /admin-dashboard
     * physio@example.com                       → /physio-dashboard
     * patient1@example.com … patient3@example.com → /patient-dashboard
     *
     * DemoDataSeeder → PhysioPanelDemoSeeder (all /physio-dashboard pages for physio@example.com)
     * plus admin analytics/notifications demo content.
     *
     * Physio-only reseed: php artisan db:seed --class=PhysioPanelDemoSeeder
     */
    public function run(): void
    {
        $this->call(AdminSettingSeeder::class);
        $this->call(TransactionCategorySeeder::class);
        $this->call(ExpenseCategorySeeder::class);
        $this->call(SubscriptionPlanSeeder::class);
        $this->call(AddonCatalogSeeder::class);
        $this->call(PhysicalExamTemplateSeeder::class);

        $this->call(AdminAccountSeeder::class);

        $this->call(DemoTherapistAccountSeeder::class);

        $this->call(PatientSeeder::class);

        $this->call(DemoDataSeeder::class);

        // Opt-in only — never runs unless SEED_FULL_DEMO=true (or 1).
        // Prefer: php artisan db:seed --class=FullDemoDatasetSeeder
        if (filter_var(env('SEED_FULL_DEMO', false), FILTER_VALIDATE_BOOLEAN)) {
            $this->call(FullDemoDatasetSeeder::class);
        }
    }
}
