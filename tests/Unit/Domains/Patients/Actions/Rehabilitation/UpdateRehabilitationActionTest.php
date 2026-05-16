<?php

declare(strict_types=1);

use App\Domains\Patients\Actions\Rehabilitation\UpdateRehabilitationAction;
use App\Domains\Patients\DTO\Rehabilitation\UpdateRehabilitationData;
use App\Domains\Patients\Models\PreviousRehabilation;

it('updates rehabilitation fields in the database', function () {
    $record = PreviousRehabilation::factory()->create(['condition' => 'Old']);

    $data = new UpdateRehabilitationData(
        condition: 'Updated condition',
        treatmentType: 'OT',
        duration: '8 weeks',
        clinic: 'New clinic',
        notes: 'Updated',
    );

    $updated = app(UpdateRehabilitationAction::class)->execute($record, $data);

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

    expect(app(UpdateRehabilitationAction::class)->execute($record, $data))
        ->toBeInstanceOf(PreviousRehabilation::class);
});
