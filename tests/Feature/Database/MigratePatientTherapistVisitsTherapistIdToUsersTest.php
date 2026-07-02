<?php

declare(strict_types=1);

use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;

it('stores therapist user id on new patient therapist visit rows', function (): void {
    $profile = TherapistProfile::factory()->create();
    $patientUser = User::factory()->patient()->create();

    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $profile->user_id,
    ]);

    linkPatientToTherapist($patient, (int) $profile->user_id);

    $stored = (int) DB::table('patient_therapist_visits')
        ->where('patient_id', $patient->id)
        ->value('therapist_id');

    expect($stored)->toBe((int) $profile->user_id);
});
