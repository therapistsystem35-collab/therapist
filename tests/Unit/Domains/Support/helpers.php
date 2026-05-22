<?php

declare(strict_types=1);

use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\DB;

function makeTherapistProfile(): TherapistProfile
{
    return TherapistProfile::factory()->create();
}

function linkPatientToTherapist(Patient $patient, int $therapistUserId): void
{
    $therapistProfileId = (int) TherapistProfile::query()
        ->where('user_id', $therapistUserId)
        ->value('id');

    DB::table('patient_therapist_visits')->insert([
        'patient_id' => $patient->id,
        'therapist_id' => $therapistProfileId,
        'first_visited_at' => now(),
        'last_visited_at' => now(),
        'visits_count' => 1,
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function makePatient(?int $therapistUserId = null): Patient
{
    $user = User::factory()->patient()->create([
        'phone' => '+961'.fake()->unique()->numerify('#######'),
    ]);

    $attributes = ['user_id' => $user->id];

    if ($therapistUserId !== null) {
        $profileId = (int) TherapistProfile::query()
            ->where('user_id', $therapistUserId)
            ->value('id');

        if ($profileId !== 0) {
            $attributes['therapist_id'] = $profileId;
        }
    }

    $patient = Patient::factory()->create($attributes);

    if ($therapistUserId !== null) {
        linkPatientToTherapist($patient, $therapistUserId);
    }

    return $patient->load('user');
}

function assertRawColumnEncrypted(string $table, int $id, string $column, string $plaintext): void
{
    $raw = DB::table($table)->where('id', $id)->value($column);

    expect($raw)->not->toBe($plaintext)
        ->and((string) $raw)->toStartWith('eyJ');
}
