<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Therapists\Models\TherapistProfile;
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
     * patient@example.com  → /patient-dashboard  (created by PatientSeeder)
     */
    public function run(): void
    {
        $this->call(AdminSettingSeeder::class);
        $this->call(\App\Domains\Finance\Database\Seeders\TransactionCategorySeeder::class);

        User::firstOrCreate(
            ['email' => 'admin@example.com'],
            User::factory()->admin()->raw([
                'first_name'  => 'Admin',
                'middle_name' => null,
                'last_name'   => 'User',
                'email'       => 'admin@example.com',
            ]),
        );

        $therapist = User::firstOrCreate(
            ['email' => 'physio@example.com'],
            User::factory()->therapist()->raw([
                'first_name'  => 'Physio',
                'middle_name' => null,
                'last_name'   => 'Demo',
                'email'       => 'physio@example.com',
            ]),
        );

        if (! TherapistProfile::where('user_id', $therapist->id)->exists()) {
            TherapistProfile::factory()
                ->physicalTherapist()
                ->for($therapist)
                ->create();
        }

        $this->call(PatientSeeder::class);
    }
}
