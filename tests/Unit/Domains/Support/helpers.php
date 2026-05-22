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
    DB::table('patient_therapist_visits')->insert([
        'patient_user_id' => $patient->user_id,
        'therapist_user_id' => $therapistUserId,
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

    $patient = Patient::factory()->create([
        'user_id' => $user->id,
    ]);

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
