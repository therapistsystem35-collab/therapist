<?php

declare(strict_types=1);

use App\Domains\Patients\Interface\Repositories\IRehabilitationRepository;
use App\Domains\Patients\Models\PreviousRehabilation;

it('counts and paginates rehabilitation records for a patient', function (): void {
    $patient = makePatient();
    $repository = app(IRehabilitationRepository::class);

    PreviousRehabilation::factory()->count(5)->create(['user_id' => $patient->user_id]);

    expect($repository->countForPatient((int) $patient->user_id))->toBe(5)
        ->and($repository->paginateForPatient((int) $patient->user_id, 1, 2))->toHaveCount(2)
        ->and($repository->paginateForPatient((int) $patient->user_id, 3, 2))->toHaveCount(1);
});
