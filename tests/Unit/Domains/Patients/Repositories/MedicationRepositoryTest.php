<?php

declare(strict_types=1);

use App\Domains\Patients\Interface\Repositories\IMedicationRepository;
use App\Domains\Patients\Models\MedicationHistory;

it('does not return medications belonging to another patient', function () {
    $patient1 = makePatient();
    $patient2 = makePatient();
    $medication = MedicationHistory::factory()->create(['user_id' => $patient1->user_id]);

    $results = app(IMedicationRepository::class)->listForPatient((int) $patient2->user_id);

    expect($results->pluck('id'))->not->toContain($medication->id);
});

it('returns medications for the correct patient', function () {
    $patient = makePatient();
    $medication = MedicationHistory::factory()->create(['user_id' => $patient->user_id]);

    $results = app(IMedicationRepository::class)->listForPatient((int) $patient->user_id);

    expect($results->pluck('id'))->toContain($medication->id);
});

it('returns null when medication id does not exist', function () {
    $result = app(IMedicationRepository::class)->findById(999999);

    expect($result)->toBeNull();
});

it('returns the correct count of medications for a patient', function () {
    $patient = makePatient();
    MedicationHistory::factory()->count(2)->create(['user_id' => $patient->user_id]);

    $results = app(IMedicationRepository::class)->listForPatient((int) $patient->user_id);

    expect($results)->toHaveCount(2);
});
