<?php

declare(strict_types=1);

use App\Domains\Injuries\Actions\UpdateCaseAction;
use App\Domains\Injuries\DTO\UpdateCaseData;
use App\Domains\Injuries\Models\Injury;

it('updates case fields in the database', function () {
    $case = Injury::factory()->create(['title' => 'Old', 'status' => 'active']);

    $data = new UpdateCaseData(
        title: 'Updated case',
        diagnose: 'New diagnose',
        injuryType: 'Chronic',
        bodyArea: 'Hip',
        severity: 'Severe',
        cause: 'Overuse',
        injuryDate: '2026-03-01',
        notes: 'Updated notes',
        status: 'active',
        endDate: null,
    );

    $updated = app(UpdateCaseAction::class)->execute($case, $data);

    expect($updated->title)->toBe('Updated case')
        ->and($updated->diagnose)->toBe('New diagnose')
        ->and($updated->notes)->toBe('Updated notes');
});

it('returns the updated Injury model', function () {
    $case = Injury::factory()->create();

    $data = new UpdateCaseData(
        title: 'Title only',
        diagnose: null,
        injuryType: null,
        bodyArea: null,
        severity: null,
        cause: null,
        injuryDate: null,
        notes: null,
        status: null,
        endDate: null,
    );

    expect(app(UpdateCaseAction::class)->execute($case, $data))->toBeInstanceOf(Injury::class);
});
