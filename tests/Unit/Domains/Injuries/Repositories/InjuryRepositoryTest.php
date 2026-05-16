<?php

declare(strict_types=1);

use App\Domains\Injuries\Interface\Repositories\IInjuryRepository;
use App\Domains\Injuries\Models\Injury;

it('does not return a case belonging to a different patient', function () {
    $patient1 = makePatient();
    $patient2 = makePatient();
    $case = Injury::factory()->create(['user_id' => $patient1->user_id]);

    $result = app(IInjuryRepository::class)
        ->findForPatient((int) $case->id, (int) $patient2->user_id);

    expect($result)->toBeNull();
});

it('returns the case for the correct patient', function () {
    $patient = makePatient();
    $case = Injury::factory()->create(['user_id' => $patient->user_id]);

    $result = app(IInjuryRepository::class)
        ->findForPatient((int) $case->id, (int) $patient->user_id);

    expect($result)->not->toBeNull()
        ->and($result->id)->toBe($case->id);
});

it('does not list cases for another therapist on the same patient', function () {
    $therapist1 = makeTherapistProfile();
    $therapist2 = makeTherapistProfile();
    $patient = makePatient((int) $therapist1->user_id);

    Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist1->user_id,
    ]);

    $results = app(IInjuryRepository::class)
        ->listForPatient((int) $patient->user_id, (int) $therapist2->user_id);

    expect($results)->toBeEmpty();
});

it('lists cases scoped to patient and therapist', function () {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);

    $results = app(IInjuryRepository::class)
        ->listForPatient((int) $patient->user_id, (int) $therapist->user_id);

    expect($results)->toHaveCount(1)
        ->and($results->first()->id)->toBe($case->id);
});
