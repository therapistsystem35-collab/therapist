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
        dischargeSummary: null,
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
        dischargeSummary: null,
    );

    expect(app(UpdateCaseAction::class)->execute($case, $data))->toBeInstanceOf(Injury::class);
});

function updateCaseDataFor(Injury $case, array $overrides = []): UpdateCaseData
{
    $defaults = [
        'title' => $case->title,
        'diagnose' => $case->diagnose,
        'injuryType' => $case->injury_type,
        'bodyArea' => $case->body_area,
        'severity' => $case->severity,
        'cause' => $case->cause,
        'injuryDate' => $case->injury_date?->format('Y-m-d'),
        'notes' => $case->notes,
        'status' => $case->status,
        'endDate' => $case->end_date?->format('Y-m-d'),
        'dischargeSummary' => $case->discharge_summary,
    ];

    $merged = array_merge($defaults, $overrides);

    return new UpdateCaseData(...$merged);
}

it('persists a discharge summary written through a normal case update, like notes', function () {
    $case = Injury::factory()->create(['status' => 'active', 'discharge_summary' => null]);

    $updated = app(UpdateCaseAction::class)->execute(
        $case,
        updateCaseDataFor($case, ['dischargeSummary' => 'Full recovery, no restrictions on activity.']),
    );

    expect($updated->discharge_summary)->toBe('Full recovery, no restrictions on activity.')
        ->and($updated->fresh()->discharge_summary)->toBe('Full recovery, no restrictions on activity.');

    assertRawColumnEncrypted('injuries', (int) $updated->id, 'discharge_summary', 'Full recovery, no restrictions on activity.');
});

it('overwrites an existing discharge summary the same way notes is overwritten', function () {
    $case = Injury::factory()->create(['status' => 'active', 'discharge_summary' => 'Original summary.']);

    $updated = app(UpdateCaseAction::class)->execute(
        $case,
        updateCaseDataFor($case, ['dischargeSummary' => 'Revised summary.']),
    );

    expect($updated->discharge_summary)->toBe('Revised summary.')
        ->and($updated->fresh()->discharge_summary)->toBe('Revised summary.');
});

it('clears the discharge summary when the update payload sends null, like notes', function () {
    $case = Injury::factory()->create(['status' => 'active', 'discharge_summary' => 'Will be cleared.']);

    $updated = app(UpdateCaseAction::class)->execute(
        $case,
        updateCaseDataFor($case, ['dischargeSummary' => null]),
    );

    expect($updated->discharge_summary)->toBeNull()
        ->and($updated->fresh()->discharge_summary)->toBeNull();
});

it('persists a discharge summary set while closing the case in the same update', function () {
    $case = Injury::factory()->create(['status' => 'active', 'discharge_summary' => null]);

    $updated = app(UpdateCaseAction::class)->execute(
        $case,
        updateCaseDataFor($case, [
            'status' => 'closed',
            'endDate' => now()->format('Y-m-d'),
            'dischargeSummary' => 'Discharged after 8 weeks of physiotherapy.',
        ]),
    );

    expect($updated->status)->toBe('closed')
        ->and($updated->discharge_summary)->toBe('Discharged after 8 weeks of physiotherapy.');
});

it('keeps the discharge summary across a reopen when it is passed through unchanged', function () {
    $case = Injury::factory()->closed()->create(['discharge_summary' => 'Discharged after initial course.']);

    $reopened = app(UpdateCaseAction::class)->execute(
        $case,
        updateCaseDataFor($case, ['status' => 'active', 'endDate' => null]),
    );

    expect($reopened->status)->toBe('active')
        ->and($reopened->discharge_summary)->toBe('Discharged after initial course.');
});
