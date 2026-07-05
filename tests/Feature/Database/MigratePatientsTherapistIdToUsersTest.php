<?php

declare(strict_types=1);

use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;

it('stores therapist user id on new patient rows', function (): void {
    $profile = TherapistProfile::factory()->create();
    $patientUser = User::factory()->patient()->create();

    $patient = Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $profile->user_id,
    ]);

    expect((int) $patient->therapist_id)->toBe((int) $profile->user_id);

    $stored = (int) DB::table('patients')->where('id', $patient->id)->value('therapist_id');

    expect($stored)->toBe((int) $profile->user_id);
});

it('factory default therapist_id references users.id', function (): void {
    $patient = Patient::factory()->create();

    expect(User::query()->whereKey($patient->therapist_id)->exists())->toBeTrue();
});
