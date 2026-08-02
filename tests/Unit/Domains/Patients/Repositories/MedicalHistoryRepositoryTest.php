<?php

declare(strict_types=1);

use App\Domains\Patients\Interface\Repositories\IMedicalHistoryRepository;
use App\Domains\Patients\Models\MedicalHistory;

it('does not return medical history belonging to another patient', function () {
    $patient1 = makePatient();
    $patient2 = makePatient();
    $record = MedicalHistory::factory()->create(['user_id' => $patient1->user_id]);

    $results = app(IMedicalHistoryRepository::class)->listForPatient((int) $patient2->user_id);

    expect($results->pluck('id'))->not->toContain($record->id);
});

it('returns medical history for the correct patient', function () {
    $patient = makePatient();
    $record = MedicalHistory::factory()->create(['user_id' => $patient->user_id]);

    $results = app(IMedicalHistoryRepository::class)->listForPatient((int) $patient->user_id);

    expect($results->pluck('id'))->toContain($record->id);
});

it('returns null when medical history id does not exist', function () {
    expect(app(IMedicalHistoryRepository::class)->findById(999999))->toBeNull();
});

it('returns the correct count of medical history rows for a patient', function () {
    $patient = makePatient();
    MedicalHistory::factory()->count(3)->create(['user_id' => $patient->user_id]);

    expect(app(IMedicalHistoryRepository::class)->listForPatient((int) $patient->user_id))->toHaveCount(3);
});

it('counts and paginates chronic conditions separately from allergies', function () {
    $patient = makePatient();
    $repository = app(IMedicalHistoryRepository::class);

    MedicalHistory::factory()->chronic()->count(3)->create(['user_id' => $patient->user_id]);
    MedicalHistory::factory()->allergy()->count(2)->create(['user_id' => $patient->user_id]);

    expect($repository->countChronicForPatient((int) $patient->user_id))->toBe(3)
        ->and($repository->countAllergiesForPatient((int) $patient->user_id))->toBe(2)
        ->and($repository->paginateChronicForPatient((int) $patient->user_id, 1, 2))->toHaveCount(2)
        ->and($repository->paginateAllergiesForPatient((int) $patient->user_id, 2, 1))->toHaveCount(1);
});

it('finds the repository page for a chronic record id', function () {
    $patient = makePatient();
    $repository = app(IMedicalHistoryRepository::class);

    $records = MedicalHistory::factory()->chronic()->count(12)->create([
        'user_id' => $patient->user_id,
    ])->sortByDesc('id')->values();

    $target = $records->get(5);

    expect($repository->findChronicPageForPatient((int) $patient->user_id, (int) $target->id, 10))->toBe(1);
});
