<?php

declare(strict_types=1);

use App\Domains\Therapists\Actions\CheckTherapistDeletableAction;
use App\Domains\Therapists\Models\TherapistProfile;
use Illuminate\Support\Facades\DB;

it('allows deletion when therapist has no blocking records', function () {
    $profile = TherapistProfile::factory()->create();

    $result = app(CheckTherapistDeletableAction::class)->execute((int) $profile->id);

    expect($result->canDelete)->toBeTrue()
        ->and($result->blockingReasons)->toBe([]);
});

it('blocks deletion when therapist has patient visit records', function () {
    $profile = TherapistProfile::factory()->create();
    $patient = \App\Domains\Users\Models\User::factory()->create(['role' => 'patient']);

    DB::table('patient_therapist_visits')->insert([
        'patient_user_id' => $patient->id,
        'therapist_user_id' => $profile->user_id,
        'is_active' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $result = app(CheckTherapistDeletableAction::class)->execute((int) $profile->id);

    expect($result->canDelete)->toBeFalse()
        ->and($result->blockingReasons)->not->toBeEmpty();
});
