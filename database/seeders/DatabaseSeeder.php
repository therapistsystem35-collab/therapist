<?php

namespace Database\Seeders;

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed demo accounts for local/Docker login (password: "password" from {@see UserFactory}).
     *
     * - Admin: http://localhost:8080/admin-dashboard (after APP_URL)
     * - Physio therapist: http://localhost:8080/physio-dashboard
     */
    public function run(): void
    {
        $this->call(AdminSettingSeeder::class);

        User::factory()->admin()->create([
            'name' => 'Admin User',
            'email' => 'admin@example.com',
        ]);

        $therapist = User::factory()->therapist()->create([
            'name' => 'Physio Therapist',
            'email' => 'therapist@example.com',
        ]);

        TherapistProfile::factory()
            ->physicalTherapist()
            ->for($therapist)
            ->create();
    }
}
