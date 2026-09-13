<?php

declare(strict_types=1);

use App\Domains\Analytics\Physio\Exports\InactivePatientsExport;
use App\Domains\Analytics\Physio\Exports\Sheets\InactivePatientsSheet;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Patients\Models\Patient;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use App\Core\Export\SimpleXlsxWriter;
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

it('neutralizes formula injection payloads in inactive patient exports', function (): void {
    Carbon::setTestNow('2026-06-16');

    $therapist = formulaInjectionMakeTherapist();
    $patient = formulaInjectionMakePatient($therapist, '=cmd|\'/c calc\'!A1', '+96170000001');

    Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
        'status' => 'active',
        'injury_date' => Carbon::today()->subDays(60)->toDateString(),
    ]);

    $export = new InactivePatientsExport($therapist->user_id);
    $row = $export->collection()->first();

    expect($row)->not->toBeNull()
        ->and($row[0])->toStartWith("'")
        ->and($row[0])->toContain('Calc')
        ->and($row[2])->toBe("'+96170000001");

    Carbon::setTestNow();
});

it('neutralizes formula injection payloads in analytics inactive patient sheet rows', function (): void {
    $sheet = new InactivePatientsSheet([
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

    $zip = new ZipArchive();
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

    $zip = new ZipArchive();
    expect($zip->open($xlsxPath))->toBeTrue();

    $sharedStrings = (string) $zip->getFromName('xl/sharedStrings.xml');
    $zip->close();

    expect($sharedStrings)->toContain('&apos;=cmd|&apos;/c calc&apos;!A1');

    @unlink($xlsxPath);
});
