<?php

declare(strict_types=1);

use App\Domains\Appointments\Models\AppointmentSchedule;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;

it('stores therapist user id on new appointment schedule rows', function (): void {
    $profile = TherapistProfile::factory()->create();
    $patientUser = User::factory()->patient()->create();

    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $profile->user_id,
    ]);

    $appointment = AppointmentSchedule::query()->create([
        'therapist_id' => $profile->user_id,
        'patient_id' => $patient->id,
        'date' => now()->addDay()->toDateString(),
        'time' => '10:00:00',
        'duration' => 45,
        'type' => 'followup',
        'status' => 'scheduled',
    ]);

    expect((int) $appointment->therapist_id)->toBe((int) $profile->user_id);

    $stored = (int) DB::table('appointment_schedules')
        ->where('id', $appointment->id)
        ->value('therapist_id');

    expect($stored)->toBe((int) $profile->user_id);
});
