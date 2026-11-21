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

/**
 * @return array<string, mixed>
 */
function latestCaseReferralBackfillReport(string $mode): array
{
    $reportPath = collect(glob(storage_path("app/reports/case-referral-backfill/case-referral-backfill-{$mode}-*.json")) ?: [])
        ->sort()
        ->last();

    expect($reportPath)->not->toBeNull();

    return json_decode((string) file_get_contents($reportPath), true, 512, JSON_THROW_ON_ERROR);
}

/**
 * @return array<string, string>
 */
function legacyReferralPatientAttributes(string $prefix, string $date): array
{
    return [
        'reffered_by' => "Dr. {$prefix}",
        'referred_date' => $date,
        'note' => "{$prefix} complaint",
        'pmh' => "{$prefix} PMH",
        'general_health_status' => "{$prefix} GHS",
        'diagnosis' => "{$prefix} diagnosis",
        'family_history' => "{$prefix} family history",
        'referral_medication' => "{$prefix} medication",
        'activities_personal' => "{$prefix} personal",
        'activities_work' => "{$prefix} work",
        'activities_devices' => "{$prefix} devices",
    ];
}

it('dry-run reports a backfill for every blank case and skipped patients without writing case data', function (): void {
    $singleCasePatient = makePatient();
    $singleCasePatient->forceFill(legacyReferralPatientAttributes('Single', '2026-02-01'))->save();
    $singleCase = Injury::factory()->forPatient($singleCasePatient)->create();

    $multiCasePatient = makePatient();
    $multiCasePatient->forceFill(legacyReferralPatientAttributes('Multi', '2026-03-02'))->save();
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

    $report = latestCaseReferralBackfillReport('dry-run');

    expect($report['processed_patients'])->toBe(4)
        ->and($report['backfilled_cases'])->toBe(3)
        ->and($report['flagged_cases'])->toBe(0)
        ->and($report['skipped_patients'])->toBe(2)
        ->and($report['unchanged_cases'])->toBe(0)
        ->and(collect($report['details']['backfilled'])->pluck('case_id')->sort()->values()->all())
        ->toBe(collect([$singleCase->id, $olderCase->id, $newestCase->id])->map(fn ($id) => (int) $id)->sort()->values()->all())
        ->and($report['details']['backfilled'][0]['filled_fields'])->toContain('referral_diagnosis', 'family_history', 'referral_medication');

    foreach ([$singleCase, $olderCase, $newestCase] as $case) {
        $fresh = $case->fresh();
        expect($fresh->referred_by_dr)->toBeNull()
            ->and($fresh->chief_complaint)->toBeNull()
            ->and($fresh->referral_diagnosis)->toBeNull();
    }

    expect($noCasePatient->fresh()->reffered_by)->toBe('Dr. No Case')
        ->and($emptySourcePatient->fresh()->reffered_by)->toBeNull();
});

it('write mode copies legacy patient data to all of the patient cases and leaves patient data untouched', function (): void {
    $patient = makePatient();
    $patient->forceFill(legacyReferralPatientAttributes('Multi', '2026-05-01'))->save();
    $olderCase = Injury::factory()->forPatient($patient)->create([
        'created_at' => now()->subDays(3),
        'updated_at' => now()->subDays(3),
    ]);
    $newestCase = Injury::factory()->forPatient($patient)->create([
        'created_at' => now()->subHour(),
        'updated_at' => now()->subHour(),
    ]);

    $this->artisan('theralink:backfill-case-referral-data')
        ->expectsOutput('Running case referral backfill in write mode.')
        ->assertExitCode(0);

    foreach ([$olderCase, $newestCase] as $case) {
        $case->refresh();

        expect($case->referred_by_dr)->toBe('Dr. Multi')
            ->and($case->date_of_referral?->format('Y-m-d'))->toBe('2026-05-01')
            ->and($case->chief_complaint)->toBe('Multi complaint')
            ->and($case->past_medical_history)->toBe('Multi PMH')
            ->and($case->general_health_status)->toBe('Multi GHS')
            ->and($case->referral_diagnosis)->toBe('Multi diagnosis')
            ->and($case->family_history)->toBe('Multi family history')
            ->and($case->referral_medication)->toBe('Multi medication')
            ->and($case->activities_personal)->toBe('Multi personal')
            ->and($case->activities_work)->toBe('Multi work')
            ->and($case->activities_devices)->toBe('Multi devices');

        assertRawColumnEncrypted('injuries', (int) $case->id, 'referral_diagnosis', 'Multi diagnosis');
        assertRawColumnEncrypted('injuries', (int) $case->id, 'family_history', 'Multi family history');
        assertRawColumnEncrypted('injuries', (int) $case->id, 'referral_medication', 'Multi medication');
    }

    $patient->refresh();

    expect($patient->reffered_by)->toBe('Dr. Multi')
        ->and($patient->note)->toBe('Multi complaint')
        ->and($patient->diagnosis)->toBe('Multi diagnosis')
        ->and($patient->activities_personal)->toBe('Multi personal');

    $report = latestCaseReferralBackfillReport('apply');

    expect($report['backfilled_cases'])->toBe(2)
        ->and($report['flagged_cases'])->toBe(0)
        ->and($report['unchanged_cases'])->toBe(0);
});

it('never overwrites non-blank case values, only fills blanks, and flags conflicting fields', function (): void {
    $patient = makePatient();
    $patient->forceFill(legacyReferralPatientAttributes('Legacy', '2026-05-01'))->save();

    $case = Injury::factory()->forPatient($patient)->create([
        'referred_by_dr' => 'Dr. Case Own',
        'referral_diagnosis' => 'Case own diagnosis',
        'chief_complaint' => null,
        'family_history' => null,
    ]);

    $this->artisan('theralink:backfill-case-referral-data')->assertExitCode(0);

    $case->refresh();

    expect($case->referred_by_dr)->toBe('Dr. Case Own')
        ->and($case->referral_diagnosis)->toBe('Case own diagnosis')
        ->and($case->chief_complaint)->toBe('Legacy complaint')
        ->and($case->family_history)->toBe('Legacy family history')
        ->and($case->referral_medication)->toBe('Legacy medication');

    $report = latestCaseReferralBackfillReport('apply');

    expect($report['backfilled_cases'])->toBe(1)
        ->and($report['flagged_cases'])->toBe(1)
        ->and($report['details']['flagged_for_manual_review'][0]['case_id'])->toBe((int) $case->id)
        ->and($report['details']['flagged_for_manual_review'][0]['conflicting_fields'])
        ->toBe(['referred_by_dr', 'referral_diagnosis'])
        ->and($report['details']['backfilled'][0]['filled_fields'])
        ->not->toContain('referred_by_dr', 'referral_diagnosis');
});

it('is idempotent: a second write run changes nothing and reports cases as unchanged', function (): void {
    $patient = makePatient();
    $patient->forceFill(legacyReferralPatientAttributes('Repeat', '2026-06-01'))->save();
    $caseA = Injury::factory()->forPatient($patient)->create();
    $caseB = Injury::factory()->forPatient($patient)->create();

    $this->artisan('theralink:backfill-case-referral-data')->assertExitCode(0);

    $afterFirst = [
        $caseA->fresh()->only(['referred_by_dr', 'chief_complaint', 'referral_diagnosis', 'updated_at']),
        $caseB->fresh()->only(['referred_by_dr', 'chief_complaint', 'referral_diagnosis', 'updated_at']),
    ];

    foreach (glob(storage_path('app/reports/case-referral-backfill/case-referral-backfill-*.json')) ?: [] as $path) {
        @unlink($path);
    }

    $this->travel(5)->minutes();

    $this->artisan('theralink:backfill-case-referral-data')->assertExitCode(0);

    $report = latestCaseReferralBackfillReport('apply');

    expect($report['backfilled_cases'])->toBe(0)
        ->and($report['flagged_cases'])->toBe(0)
        ->and($report['unchanged_cases'])->toBe(2)
        ->and([
            $caseA->fresh()->only(['referred_by_dr', 'chief_complaint', 'referral_diagnosis', 'updated_at']),
            $caseB->fresh()->only(['referred_by_dr', 'chief_complaint', 'referral_diagnosis', 'updated_at']),
        ])->toEqual($afterFirst);
});
