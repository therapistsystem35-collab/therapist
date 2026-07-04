<?php

declare(strict_types=1);

use App\Domains\Patients\Models\Patient;
use App\Domains\Storage\Models\FileUsage;
use App\Domains\Therapists\Interface\Services\ITherapistUsageService;
use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;
use Illuminate\Support\Carbon;

function usageTrendTherapist(): User
{
    $user = User::factory()->therapist()->create();
    TherapistProfile::factory()->physicalTherapist()->for($user)->create();

    return $user;
}

it('returns daily patient and storage trends for the therapist', function (): void {
    Carbon::setTestNow('2026-04-10 12:00:00');

    $user = usageTrendTherapist();

    Patient::factory()->create([
        'therapist_id' => $user->id,
        'created_at' => Carbon::parse('2026-04-08 10:00:00'),
    ]);

    Patient::factory()->count(2)->create([
        'therapist_id' => $user->id,
        'created_at' => Carbon::parse('2026-04-09 10:00:00'),
    ]);

    $fileUsage = FileUsage::query()->create([
        'user_id' => $user->id,
        'uploaded_by' => $user->id,
        'source_type' => 'patient_document',
        'source_id' => 1,
        'file_name' => 'scan.pdf',
        'file_size' => 2 * 1024 * 1024,
        'file_path' => 'patients/1/scan.pdf',
    ]);
    $fileUsage->forceFill([
        'created_at' => Carbon::parse('2026-04-09 11:00:00'),
        'updated_at' => Carbon::parse('2026-04-09 11:00:00'),
    ])->saveQuietly();

    $trends = app(ITherapistUsageService::class)->trendsForTherapist((int) $user->id, 30);

    $patientValues = array_combine($trends['patients']['labels'], $trends['patients']['values']);
    $storageValues = array_combine($trends['storage']['labels'], $trends['storage']['values']);

    expect($trends['patients']['has_data'])->toBeTrue()
        ->and($trends['storage']['has_data'])->toBeTrue()
        ->and($patientValues['Apr 08'] ?? 0)->toBe(1.0)
        ->and($patientValues['Apr 09'] ?? 0)->toBe(2.0)
        ->and($storageValues['Apr 09'] ?? 0)->toBe(2.0);

    Carbon::setTestNow();
});

it('excludes another therapist activity from usage trends', function (): void {
    Carbon::setTestNow('2026-04-10 12:00:00');

    $user = usageTrendTherapist();
    $otherUser = usageTrendTherapist();

    Patient::factory()->create([
        'therapist_id' => $otherUser->id,
        'created_at' => Carbon::parse('2026-04-09 10:00:00'),
    ]);

    FileUsage::query()->create([
        'user_id' => $otherUser->id,
        'uploaded_by' => $otherUser->id,
        'source_type' => 'patient_document',
        'source_id' => 1,
        'file_name' => 'other.pdf',
        'file_size' => 5 * 1024 * 1024,
        'file_path' => 'patients/9/other.pdf',
        'created_at' => Carbon::parse('2026-04-09 11:00:00'),
    ]);

    $trends = app(ITherapistUsageService::class)->trendsForTherapist((int) $user->id, 30);

    expect($trends['patients']['has_data'])->toBeFalse()
        ->and($trends['storage']['has_data'])->toBeFalse();

    Carbon::setTestNow();
});

it('counts soft-deleted patients on their original create date', function (): void {
    Carbon::setTestNow('2026-04-10 12:00:00');

    $user = usageTrendTherapist();

    $patient = Patient::factory()->create([
        'therapist_id' => $user->id,
        'created_at' => Carbon::parse('2026-04-07 10:00:00'),
    ]);

    $patient->delete();

    $trends = app(ITherapistUsageService::class)->trendsForTherapist((int) $user->id, 30);
    $patientValues = array_combine($trends['patients']['labels'], $trends['patients']['values']);

    expect($trends['patients']['has_data'])->toBeTrue()
        ->and($patientValues['Apr 07'] ?? 0)->toBe(1.0);

    Carbon::setTestNow();
});
