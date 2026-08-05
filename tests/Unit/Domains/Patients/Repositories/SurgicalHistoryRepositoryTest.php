<?php

declare(strict_types=1);

use App\Domains\Patients\Interface\Repositories\ISurgicalHistoryRepository;
use App\Domains\Patients\Models\SurgicalHistory;

it('counts and paginates surgical history records for a patient', function (): void {
    $patient = makePatient();
    $repository = app(ISurgicalHistoryRepository::class);

    SurgicalHistory::factory()->count(4)->create(['user_id' => $patient->user_id]);

    expect($repository->countForPatient((int) $patient->user_id))->toBe(4)
        ->and($repository->paginateForPatient((int) $patient->user_id, 1, 3))->toHaveCount(3)
        ->and($repository->paginateForPatient((int) $patient->user_id, 2, 3))->toHaveCount(1);
});
