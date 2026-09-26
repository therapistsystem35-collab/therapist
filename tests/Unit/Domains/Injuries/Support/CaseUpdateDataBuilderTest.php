<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Support\CaseUpdateDataBuilder;
use Illuminate\Support\Carbon;

it('builds UpdateCaseData from injury without overrides', function (): void {
    $injury = new Injury([
        'title' => 'Knee Pain',
        'diagnose' => 'Patellar tendinitis',
        'injury_type' => 'acute',
        'body_area' => 'knee',
        'severity' => 'moderate',
        'cause' => 'Running',
        'injury_date' => Carbon::parse('2026-01-15'),
        'notes' => 'Patient reports pain after 5k',
        'status' => 'active',
        'end_date' => null,
        'discharge_summary' => null,
    ]);

    $data = CaseUpdateDataBuilder::fromInjury($injury);

    expect($data->title)->toBe('Knee Pain')
        ->and($data->diagnose)->toBe('Patellar tendinitis')
        ->and($data->injuryType)->toBe('acute')
        ->and($data->bodyArea)->toBe('knee')
        ->and($data->severity)->toBe('moderate')
        ->and($data->cause)->toBe('Running')
        ->and($data->injuryDate)->toBe('2026-01-15')
        ->and($data->notes)->toBe('Patient reports pain after 5k')
        ->and($data->status)->toBe('active')
        ->and($data->endDate)->toBeNull()
        ->and($data->dischargeSummary)->toBeNull();
});

it('applies overrides when building UpdateCaseData', function (): void {
    $injury = new Injury([
        'title' => 'Knee Pain',
        'diagnose' => 'Patellar tendinitis',
        'injury_type' => 'acute',
        'body_area' => 'knee',
        'severity' => 'moderate',
        'cause' => 'Running',
        'injury_date' => Carbon::parse('2026-01-15'),
        'notes' => 'Initial notes',
        'status' => 'active',
        'end_date' => null,
        'discharge_summary' => null,
    ]);

    $data = CaseUpdateDataBuilder::fromInjury($injury, [
        'notes' => 'Updated notes',
        'status' => 'closed',
        'endDate' => '2026-02-28',
        'dischargeSummary' => 'Fully recovered',
    ]);

    expect($data->title)->toBe('Knee Pain')
        ->and($data->notes)->toBe('Updated notes')
        ->and($data->status)->toBe('closed')
        ->and($data->endDate)->toBe('2026-02-28')
        ->and($data->dischargeSummary)->toBe('Fully recovered');
});
