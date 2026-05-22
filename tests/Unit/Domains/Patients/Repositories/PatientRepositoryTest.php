<?php

declare(strict_types=1);

use App\Domains\Patients\Interface\Repositories\IPatientRepository;
use App\Domains\Patients\Models\Patient;

it('does not return patients belonging to another therapist', function () {
    $therapist1 = makeTherapistProfile();
    $therapist2 = makeTherapistProfile();
    $patient = makePatient((int) $therapist1->user_id);

    $result = app(IPatientRepository::class)
        ->findForTherapist((int) $patient->id, (int) $therapist2->user_id);

    expect($result)->toBeNull();
});

it('returns the correct patient for the owning therapist', function () {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    $result = app(IPatientRepository::class)
        ->findForTherapist((int) $patient->id, (int) $therapist->user_id);

    expect($result)->not->toBeNull()
        ->and($result->id)->toBe($patient->id);
});

it('lists only patients linked to the requesting therapist', function () {
    $therapist1 = makeTherapistProfile();
    $therapist2 = makeTherapistProfile();
    $owned = makePatient((int) $therapist1->user_id);
    makePatient((int) $therapist2->user_id);

    $results = app(IPatientRepository::class)->listForTherapist((int) $therapist1->user_id, null);

    expect($results)->toHaveCount(1)
        ->and($results->first()->id)->toBe($owned->id);
});

it('returns null when the patient record does not exist for the therapist', function () {
    $therapist = makeTherapistProfile();

    $result = app(IPatientRepository::class)
        ->findForTherapist(999999, (int) $therapist->user_id);

    expect($result)->toBeNull();
});

it('filters patients by search term for the therapist', function () {
    $therapist = makeTherapistProfile();
    $match = makePatient((int) $therapist->user_id);
    $match->user->update(['first_name' => 'UniqueSearchName']);
    makePatient((int) $therapist->user_id);

    $results = app(IPatientRepository::class)
        ->listForTherapist((int) $therapist->user_id, 'UniqueSearchName');

    expect($results)->toHaveCount(1)
        ->and($results->first()->id)->toBe($match->id);
});
