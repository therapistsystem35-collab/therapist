<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;

afterEach(function (): void {
    $reportDir = storage_path('app/reports/case-referral-backfill');

    if (! is_dir($reportDir)) {
        return;
    }

    foreach (glob($reportDir.'/case-referral-backfill-*.json') ?: [] as $path) {
        @unlink($path);
    }
});

it('dry-run reports single-case backfills, multi-case flags, and skipped patients without writing case data', function (): void {
    $singleCasePatient = makePatient();
    $singleCasePatient->forceFill([
        'reffered_by' => 'Dr. Single',
        'referred_date' => '2026-02-01',
        'note' => 'Single chief complaint',
        'pmh' => 'Single PMH',
        'general_health_status' => 'Single GHS',
        'activities_personal' => 'Single personal',
        'activities_work' => 'Single work',
        'activities_devices' => 'Single devices',
    ])->save();
    $singleCase = Injury::factory()->forPatient($singleCasePatient)->create([
        'referred_by_dr' => null,
        'chief_complaint' => null,
    ]);

    $multiCasePatient = makePatient();
    $multiCasePatient->forceFill([
        'reffered_by' => 'Dr. Multi',
        'referred_date' => '2026-03-02',
        'note' => 'Multi chief complaint',
        'pmh' => 'Multi PMH',
        'general_health_status' => 'Multi GHS',
        'activities_personal' => 'Multi personal',
        'activities_work' => 'Multi work',
        'activities_devices' => 'Multi devices',
    ])->save();
    $olderCase = Injury::factory()->forPatient($multiCasePatient)->create([
        'created_at' => now()->subDays(2),
        'updated_at' => now()->subDays(2),
    ]);
    $newestCase = Injury::factory()->forPatient($multiCasePatient)->create([
        'created_at' => now()->subDay(),
        'updated_at' => now()->subDay(),
    ]);

    $noCasePatient = makePatient();
    $noCasePatient->forceFill([
        'reffered_by' => 'Dr. No Case',
        'note' => 'No case complaint',
    ])->save();

    $emptySourcePatient = makePatient();

    $this->artisan('theralink:backfill-case-referral-data', ['--dry-run' => true])
        ->expectsOutput('Running case referral backfill in dry-run mode.')
        ->assertExitCode(0);

    $reportPath = collect(glob(storage_path('app/reports/case-referral-backfill/case-referral-backfill-dry-run-*.json')) ?: [])
        ->sort()
        ->last();

    expect($reportPath)->not->toBeNull();

    $report = json_decode((string) file_get_contents($reportPath), true, 512, JSON_THROW_ON_ERROR);

    expect($report['processed_patients'])->toBe(4)
        ->and($report['backfilled_cases'])->toBe(2)
        ->and($report['flagged_cases'])->toBe(1)
        ->and($report['skipped_patients'])->toBe(2)
        ->and($report['unchanged_cases'])->toBe(0)
        ->and($report['details']['backfilled'])->toHaveCount(2)
        ->and($report['details']['flagged_for_manual_review'][0]['case_id'])->toBe((int) $olderCase->id);

    expect($singleCase->fresh()->referred_by_dr)->toBeNull()
        ->and($newestCase->fresh()->chief_complaint)->toBeNull()
        ->and($noCasePatient->fresh()->reffered_by)->toBe('Dr. No Case')
        ->and($emptySourcePatient->fresh()->reffered_by)->toBeNull();
});

it('write mode backfills only the newest case for multi-case patients and leaves legacy patient data untouched', function (): void {
    $singleCasePatient = makePatient();
    $singleCasePatient->forceFill([
        'reffered_by' => 'Dr. Single',
        'referred_date' => '2026-04-01',
        'note' => 'Single complaint',
        'pmh' => 'Single PMH',
        'general_health_status' => 'Single GHS',
        'activities_personal' => 'Single personal',
        'activities_work' => 'Single work',
        'activities_devices' => 'Single devices',
    ])->save();
    $singleCase = Injury::factory()->forPatient($singleCasePatient)->create();

    $multiCasePatient = makePatient();
    $multiCasePatient->forceFill([
        'reffered_by' => 'Dr. Multi',
        'referred_date' => '2026-05-01',
        'note' => 'Multi complaint',
        'pmh' => 'Multi PMH',
        'general_health_status' => 'Multi GHS',
        'activities_personal' => 'Multi personal',
        'activities_work' => 'Multi work',
        'activities_devices' => 'Multi devices',
    ])->save();
    $olderCase = Injury::factory()->forPatient($multiCasePatient)->create([
        'created_at' => now()->subDays(3),
        'updated_at' => now()->subDays(3),
    ]);
    $newestCase = Injury::factory()->forPatient($multiCasePatient)->create([
        'created_at' => now()->subHour(),
        'updated_at' => now()->subHour(),
    ]);

    $this->artisan('theralink:backfill-case-referral-data')
        ->expectsOutput('Running case referral backfill in write mode.')
        ->assertExitCode(0);

    $singleCase->refresh();
    $olderCase->refresh();
    $newestCase->refresh();
    $multiCasePatient->refresh();

    expect($singleCase->referred_by_dr)->toBe('Dr. Single')
        ->and($singleCase->date_of_referral?->format('Y-m-d'))->toBe('2026-04-01')
        ->and($singleCase->chief_complaint)->toBe('Single complaint')
        ->and($singleCase->past_medical_history)->toBe('Single PMH')
        ->and($singleCase->general_health_status)->toBe('Single GHS')
        ->and($singleCase->activities_personal)->toBe('Single personal')
        ->and($singleCase->activities_work)->toBe('Single work')
        ->and($singleCase->activities_devices)->toBe('Single devices');

    expect($olderCase->referred_by_dr)->toBeNull()
        ->and($olderCase->chief_complaint)->toBeNull();

    expect($newestCase->referred_by_dr)->toBe('Dr. Multi')
        ->and($newestCase->date_of_referral?->format('Y-m-d'))->toBe('2026-05-01')
        ->and($newestCase->chief_complaint)->toBe('Multi complaint')
        ->and($newestCase->past_medical_history)->toBe('Multi PMH')
        ->and($newestCase->general_health_status)->toBe('Multi GHS')
        ->and($newestCase->activities_personal)->toBe('Multi personal')
        ->and($newestCase->activities_work)->toBe('Multi work')
        ->and($newestCase->activities_devices)->toBe('Multi devices');

    expect($multiCasePatient->reffered_by)->toBe('Dr. Multi')
        ->and($multiCasePatient->note)->toBe('Multi complaint')
        ->and($multiCasePatient->activities_personal)->toBe('Multi personal');

    $reportPath = collect(glob(storage_path('app/reports/case-referral-backfill/case-referral-backfill-apply-*.json')) ?: [])
        ->sort()
        ->last();

    expect($reportPath)->not->toBeNull();

    $report = json_decode((string) file_get_contents($reportPath), true, 512, JSON_THROW_ON_ERROR);

    expect($report['backfilled_cases'])->toBe(2)
        ->and($report['flagged_cases'])->toBe(1)
        ->and($report['details']['flagged_for_manual_review'][0]['case_id'])->toBe((int) $olderCase->id);
});
