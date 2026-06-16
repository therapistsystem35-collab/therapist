<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Database\Seeder;

class PatientSeeder extends Seeder
{
    /**
     * Seed a demo patient account for local development.
     *
     * - Patient portal: /patient-dashboard
     * - Credentials: patient@example.com / password
     */
    public function run(): void
    {
        $patientUser = User::firstOrCreate(
            ['email' => 'patient@example.com'],
            [
                'first_name'        => 'Sarah',
                'middle_name'       => null,
                'last_name'         => 'Demo',
                'phone'             => '+96170000001',
                'date_of_birth'     => '1992-06-15',
                'gender'            => 'female',
                'password'          => 'password',
                'role'              => 'patient',
                'is_active'         => true,
                'account_activated' => true,
                'activated_at'      => now(),
            ],
        );

        $therapistProfile = TherapistProfile::first();

        if ($therapistProfile === null) {
            return;
        }

        Patient::firstOrCreate(
            ['user_id' => $patientUser->id, 'therapist_id' => $therapistProfile->id],
            [
                'file_no'          => 'DEMO-P001',
                'first_visit_date' => now()->subMonths(2)->toDateString(),
                'is_active'        => true,
            ],
        );
    }
}
