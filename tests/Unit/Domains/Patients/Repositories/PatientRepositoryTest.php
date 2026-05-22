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
    $match->user->update([
        'first_name' => 'Aurelia',
        'middle_name' => 'Beatrix',
        'last_name' => 'Hawthorne',
        'phone' => '+96171234567',
        'email' => 'aurelia.hawthorne@example.com',
    ]);

    $other = makePatient((int) $therapist->user_id);
    $other->user->update([
        'first_name' => 'Roland',
        'middle_name' => null,
        'last_name' => 'Smith',
        'phone' => '+96170000001',
        'email' => 'roland.smith@example.com',
    ]);

    $repo = app(IPatientRepository::class);

    expect($repo->listForTherapist((int) $therapist->user_id, 'Aurelia'))
        ->toHaveCount(1)
        ->and($repo->listForTherapist((int) $therapist->user_id, 'Aurelia')->first()->id)->toBe($match->id);

    expect($repo->listForTherapist((int) $therapist->user_id, 'hawthorne'))
        ->toHaveCount(1)
        ->and($repo->listForTherapist((int) $therapist->user_id, 'hawthorne')->first()->id)->toBe($match->id);

    expect($repo->listForTherapist((int) $therapist->user_id, 'Aurelia Hawthorne'))
        ->toHaveCount(1)
        ->and($repo->listForTherapist((int) $therapist->user_id, 'Aurelia Hawthorne')->first()->id)->toBe($match->id);

    expect($repo->listForTherapist((int) $therapist->user_id, '71234567'))
        ->toHaveCount(1)
        ->and($repo->listForTherapist((int) $therapist->user_id, '71234567')->first()->id)->toBe($match->id);

    expect($repo->listForTherapist((int) $therapist->user_id, 'aurelia.hawthorne@example.com'))
        ->toHaveCount(1)
        ->and($repo->listForTherapist((int) $therapist->user_id, 'aurelia.hawthorne@example.com')->first()->id)->toBe($match->id);

    $otherTherapist = makeTherapistProfile();
    $otherTherapistPatient = makePatient((int) $otherTherapist->user_id);
    $otherTherapistPatient->user->update([
        'first_name' => 'Aurelia',
        'last_name' => 'Hawthorne',
    ]);

    expect($repo->listForTherapist((int) $therapist->user_id, 'NoSuchThingZZZ'))
        ->toHaveCount(0);
});

it('filters patients by date of birth', function () {
    $therapist = makeTherapistProfile();

    $match = makePatient((int) $therapist->user_id);
    $match->user->update(['date_of_birth' => '1985-06-15']);

    $other = makePatient((int) $therapist->user_id);
    $other->user->update(['date_of_birth' => '1990-02-20']);

    $repo = app(IPatientRepository::class);

    $results = $repo->listForTherapist((int) $therapist->user_id, null, '1985-06-15');

    expect($results)->toHaveCount(1)
        ->and($results->first()->id)->toBe($match->id);

    expect($repo->listForTherapist((int) $therapist->user_id, null, '2000-01-01'))
        ->toHaveCount(0);
});
