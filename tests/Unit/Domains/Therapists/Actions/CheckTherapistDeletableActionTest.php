<?php

declare(strict_types=1);

use App\Domains\Therapists\Actions\CheckTherapistDeletableAction;
use App\Domains\Therapists\Models\TherapistProfile;

it('allows deletion when therapist has no blocking records', function () {
    $profile = TherapistProfile::factory()->create();

    $result = app(CheckTherapistDeletableAction::class)->execute((int) $profile->id);

    expect($result->canDelete)->toBeTrue()
        ->and($result->blockingReasons)->toBe([]);
});

it('blocks deletion when therapist has patient records', function () {
    $profile = TherapistProfile::factory()->create();
    $patientUser = \App\Domains\Users\Models\User::factory()->patient()->create();

    \App\Domains\Patients\Models\Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => (int) $profile->user_id,
    ]);

    $result = app(CheckTherapistDeletableAction::class)->execute((int) $profile->id);

    expect($result->canDelete)->toBeFalse()
        ->and($result->blockingReasons)->not->toBeEmpty();
});
