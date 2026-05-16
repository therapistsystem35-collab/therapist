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
