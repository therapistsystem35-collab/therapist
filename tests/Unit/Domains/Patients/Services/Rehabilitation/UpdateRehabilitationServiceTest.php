<?php

declare(strict_types=1);

use App\Domains\Patients\DTO\Rehabilitation\UpdateRehabilitationData;
use App\Domains\Patients\Models\PreviousRehabilation;
use App\Domains\Patients\Services\RehabilitationService;

it('updates rehabilitation fields in the database', function () {
    $record = PreviousRehabilation::factory()->create(['condition' => 'Old']);

    $data = new UpdateRehabilitationData(
        condition: 'Updated condition',
        treatmentType: 'OT',
        duration: '8 weeks',
        clinic: 'New clinic',
        notes: 'Updated',
    );

    $updated = app(RehabilitationService::class)->update($record, $data);

    expect($updated->condition)->toBe('Updated condition')
        ->and($updated->clinic)->toBe('New clinic');
});

it('returns the updated PreviousRehabilation model', function () {
    $record = PreviousRehabilation::factory()->create();

    $data = new UpdateRehabilitationData(
        condition: 'Condition',
        treatmentType: null,
        duration: null,
        clinic: null,
        notes: null,
    );

    expect(app(RehabilitationService::class)->update($record, $data))
        ->toBeInstanceOf(PreviousRehabilation::class);
});
