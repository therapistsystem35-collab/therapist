<?php

declare(strict_types=1);

use App\Core\Export\SimpleXlsxWriter;
use App\Domains\Analytics\Physio\Exports\UnbookedPatientsExport;
use App\Domains\Analytics\Physio\Exports\Sheets\NoShowBySlotSheet;
use App\Domains\Analytics\Physio\Exports\Sheets\RemindersSentSheet;
use App\Domains\Analytics\Physio\Exports\Sheets\UnbookedPatientsSheet;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Carbon\Carbon;

function formulaInjectionMakeTherapist(): TherapistProfile
{
    $user = User::factory()->therapist()->create();

    return TherapistProfile::factory()->physicalTherapist()->create(['user_id' => $user->id]);
}

function formulaInjectionMakePatient(
    TherapistProfile $therapist,
    string $firstName,
    ?string $phone = null,
): Patient {
    $patientUser = User::factory()->create([
        'first_name' => $firstName,
        'last_name' => 'ExportTest',
        'phone' => $phone,
    ]);

    return Patient::factory()->create([
        'user_id' => $patientUser->id,
        'therapist_id' => $therapist->user_id,
        'created_at' => Carbon::today()->subDays(45),
    ]);
}

it('neutralizes formula injection payloads in the mid-treatment patients export', function (): void {
    Carbon::setTestNow('2026-06-16');

    $therapist = formulaInjectionMakeTherapist();
    $patient = formulaInjectionMakePatient($therapist, '=cmd|\'/c calc\'!A1', '+96170000001');

    Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
        'status' => 'active',
        'injury_date' => Carbon::today()->subDays(60)->toDateString(),
    ]);

    $export = new UnbookedPatientsExport($therapist->user_id);
    $row = $export->collection()->first();

    expect($row)->not->toBeNull()
        ->and($row[0])->toStartWith("'")
        ->and($row[0])->toContain('Calc')
        ->and($row[2])->toBe("'+96170000001");

    Carbon::setTestNow();
});

it('neutralizes formula injection payloads in the analytics mid-treatment sheet rows', function (): void {
    $sheet = new UnbookedPatientsSheet([
        'patients' => [[
            'full_name' => '=HYPERLINK("http://evil.example","click")',
            'file_no' => '-001',
            'last_session_date' => '2026-06-01',
            'days_inactive' => 30,
            'open_cases_count' => 1,
        ]],
    ]);

    $row = $sheet->array()[0];

    expect($row[0])->toBe("'=HYPERLINK(\"http://evil.example\",\"click\")")
        ->and($row[1])->toBe("'-001")
        ->and($row[3])->toBe(30);
});

/*
 * The reminders sheet writes a signed trend ("+3"), which Excel reads as a
 * formula unless it is escaped. Same for the no-show grid, whose cells are
 * app-generated but flow through the same writer.
 */
it('neutralizes a leading-plus trend value in the reminders sheet', function (): void {
    $sheet = new RemindersSentSheet(
        ['count' => 12, 'trend' => '+3', 'trend_up' => true],
        ['labels' => ['Jun 01'], 'sent' => [12]],
    );

    $rows = $sheet->array();
    $trendRow = collect($rows)->firstWhere(0, 'Change vs previous period');

    expect($trendRow[1])->toBe("'+3")
        // The integer count is untouched: only strings are escaped.
        ->and(collect($rows)->firstWhere(0, 'Reminders sent in period')[1])->toBe(12);
});

it('escapes a formula payload that reaches a no-show heatmap label', function (): void {
    $sheet = new NoShowBySlotSheet([
        'has_data' => true,
        'min_sample' => 10,
        'rated' => 12,
        'missed' => 3,
        'attended' => 9,
        'unconfirmed' => 0,
        'overall_rate' => 25,
        'hours' => [['hour' => 9, 'label' => '=cmd|calc!A1']],
        'rows' => [[
            'day' => '=HYPERLINK("http://evil")',
            'cells' => [['rate' => 25, 'missed' => 3, 'attended' => 9, 'rated' => 12, 'sparse' => false, 'level' => 2]],
            'rate' => 25,
            'rated' => 12,
            'sparse' => false,
        ]],
    ]);

    $flat = collect($sheet->array())->flatten()->all();

    expect($flat)->toContain("'=cmd|calc!A1")
        ->and($flat)->toContain("'=HYPERLINK(\"http://evil\")")
        ->and($flat)->not->toContain('=cmd|calc!A1');
});

it('keeps legitimate business names readable in spreadsheet exports', function (): void {
    $tempPath = tempnam(sys_get_temp_dir(), 'theralink-formula-test-');
    expect($tempPath)->not->toBeFalse();

    $xlsxPath = $tempPath.'.xlsx';
    rename($tempPath, $xlsxPath);

    SimpleXlsxWriter::toFile(
        $xlsxPath,
        ['Category'],
        [['-Discount']],
    );

    $zip = new ZipArchive;
    expect($zip->open($xlsxPath))->toBeTrue();

    $sharedStrings = (string) $zip->getFromName('xl/sharedStrings.xml');
    $zip->close();

    expect($sharedStrings)->toContain('&apos;-Discount');

    @unlink($xlsxPath);
});

it('sanitizes free-text cells written by SimpleXlsxWriter', function (): void {
    $tempPath = tempnam(sys_get_temp_dir(), 'theralink-formula-test-');
    expect($tempPath)->not->toBeFalse();

    $xlsxPath = $tempPath.'.xlsx';
    rename($tempPath, $xlsxPath);

    SimpleXlsxWriter::toFile(
        $xlsxPath,
        ['Description'],
        [['=cmd|\'/c calc\'!A1']],
    );

    $zip = new ZipArchive;
    expect($zip->open($xlsxPath))->toBeTrue();

    $sharedStrings = (string) $zip->getFromName('xl/sharedStrings.xml');
    $zip->close();

    expect($sharedStrings)->toContain('&apos;=cmd|&apos;/c calc&apos;!A1');

    @unlink($xlsxPath);
});
