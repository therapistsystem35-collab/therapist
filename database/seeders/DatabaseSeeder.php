<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Users\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed canonical demo accounts — safe to re-run (idempotent).
     *
     * password for all accounts: "password"
     *
     * admin@example.com    → /admin-dashboard
     * physio@example.com   → /physio-dashboard
     * patient1@example.com → /patient-dashboard  (see PatientSeeder::DEMO_PATIENT_EMAIL)
     *
     * DemoDataSeeder adds library, clinical, analytics, finance, and admin demo content.
     */
    public function run(): void
    {
        $this->call(AdminSettingSeeder::class);
        $this->call(\App\Domains\Finance\Database\Seeders\TransactionCategorySeeder::class);
        $this->call(SubscriptionPlanSeeder::class);

        User::firstOrCreate(
            ['email' => 'admin@example.com'],
            User::factory()->admin()->raw([
                'first_name'  => 'Admin',
                'middle_name' => null,
                'last_name'   => 'User',
                'email'       => 'admin@example.com',
            ]),
        );

        $this->call(DemoTherapistAccountSeeder::class);

        $this->call(PatientSeeder::class);

        $this->call(DemoDataSeeder::class);
    }
}
