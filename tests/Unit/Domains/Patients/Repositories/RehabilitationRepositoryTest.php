<?php

declare(strict_types=1);

use App\Domains\Patients\Interface\Repositories\IRehabilitationRepository;
use App\Domains\Patients\Models\PreviousRehabilation;

it('does not return rehabilitation records belonging to another patient', function () {
    $patient1 = makePatient();
    $patient2 = makePatient();
    $record = PreviousRehabilation::factory()->create(['user_id' => $patient1->user_id]);

    $results = app(IRehabilitationRepository::class)->listForPatient((int) $patient2->user_id);

    expect($results->pluck('id'))->not->toContain($record->id);
});

it('returns rehabilitation records for the correct patient', function () {
    $patient = makePatient();
    $record = PreviousRehabilation::factory()->create(['user_id' => $patient->user_id]);

    $results = app(IRehabilitationRepository::class)->listForPatient((int) $patient->user_id);

    expect($results->pluck('id'))->toContain($record->id);
});

it('returns the correct count of rehabilitation rows for a patient', function () {
    $patient = makePatient();
    PreviousRehabilation::factory()->count(2)->create(['user_id' => $patient->user_id]);

    expect(app(IRehabilitationRepository::class)->listForPatient((int) $patient->user_id))->toHaveCount(2);
});
