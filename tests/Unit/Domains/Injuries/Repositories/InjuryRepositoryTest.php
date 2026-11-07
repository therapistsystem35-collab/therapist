<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Repositories\InjuryRepository;

it('does not return a case belonging to a different patient', function () {
    $patient1 = makePatient();
    $patient2 = makePatient();
    $case = Injury::factory()->create(['user_id' => $patient1->user_id]);

    $result = app(InjuryRepository::class)
        ->findForPatient((int) $case->id, (int) $patient2->user_id, (int) $case->therapist_id);

    expect($result)->toBeNull();
});

it('does not return a case another therapist opened for the same patient', function () {
    $patient = makePatient();
    $case = Injury::factory()->create(['user_id' => $patient->user_id]);
    $other = makeTherapistProfile();

    $result = app(InjuryRepository::class)
        ->findForPatient((int) $case->id, (int) $patient->user_id, (int) $other->user_id);

    expect($result)->toBeNull();
});

it('returns the case for the correct patient and therapist', function () {
    $patient = makePatient();
    $case = Injury::factory()->create(['user_id' => $patient->user_id]);

    $result = app(InjuryRepository::class)
        ->findForPatient((int) $case->id, (int) $patient->user_id, (int) $case->therapist_id);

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

    $results = app(InjuryRepository::class)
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

    $results = app(InjuryRepository::class)
        ->listForPatient((int) $patient->user_id, (int) $therapist->user_id);

    expect($results)->toHaveCount(1)
        ->and($results->first()->id)->toBe($case->id);
});

it('listForPatient hydrates list columns without unused encrypted clinical blobs', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);

    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
        'title' => 'Knee sprain',
        'cause' => 'Twisted during run',
        'diagnose' => 'Should not hydrate on case list',
        'notes' => 'Secret session notes',
        'chief_complaint' => 'Secret complaint',
        'discharge_summary' => 'Secret discharge',
        'past_medical_history' => 'Secret PMH',
        'general_health_status' => 'Secret health',
        'activities_personal' => 'Secret personal',
        'activities_work' => 'Secret work',
        'activities_leisure' => 'Secret leisure',
        'activities_devices' => 'Secret devices',
    ]);

    $row = app(InjuryRepository::class)
        ->listForPatient((int) $patient->user_id, (int) $therapist->user_id)
        ->firstWhere('id', $case->id);

    expect($row)->not->toBeNull()
        ->and($row->title)->toBe('Knee sprain')
        ->and($row->cause)->toBe('Twisted during run')
        ->and(array_key_exists('cause', $row->getAttributes()))->toBeTrue()
        ->and(array_key_exists('diagnose', $row->getAttributes()))->toBeFalse()
        ->and(array_key_exists('notes', $row->getAttributes()))->toBeFalse()
        ->and(array_key_exists('chief_complaint', $row->getAttributes()))->toBeFalse()
        ->and(array_key_exists('discharge_summary', $row->getAttributes()))->toBeFalse()
        ->and(array_key_exists('past_medical_history', $row->getAttributes()))->toBeFalse()
        ->and(array_key_exists('general_health_status', $row->getAttributes()))->toBeFalse()
        ->and(array_key_exists('activities_personal', $row->getAttributes()))->toBeFalse()
        ->and(array_key_exists('activities_work', $row->getAttributes()))->toBeFalse()
        ->and(array_key_exists('activities_leisure', $row->getAttributes()))->toBeFalse()
        ->and(array_key_exists('activities_devices', $row->getAttributes()))->toBeFalse();
});
