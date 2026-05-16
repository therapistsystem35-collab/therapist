<?php

declare(strict_types=1);

use App\Domains\Patients\Interface\Repositories\ISurgicalHistoryRepository;
use App\Domains\Patients\Models\SurgicalHistory;

it('does not return surgical history belonging to another patient', function () {
    $patient1 = makePatient();
    $patient2 = makePatient();
    $record = SurgicalHistory::factory()->create(['user_id' => $patient1->user_id]);

    $results = app(ISurgicalHistoryRepository::class)->listForPatient((int) $patient2->user_id);

    expect($results->pluck('id'))->not->toContain($record->id);
});

it('returns surgical history for the correct patient', function () {
    $patient = makePatient();
    $record = SurgicalHistory::factory()->create(['user_id' => $patient->user_id]);

    $results = app(ISurgicalHistoryRepository::class)->listForPatient((int) $patient->user_id);

    expect($results->pluck('id'))->toContain($record->id);
});

it('returns the correct count of surgical history rows for a patient', function () {
    $patient = makePatient();
    SurgicalHistory::factory()->count(2)->create(['user_id' => $patient->user_id]);

    expect(app(ISurgicalHistoryRepository::class)->listForPatient((int) $patient->user_id))->toHaveCount(2);
});
