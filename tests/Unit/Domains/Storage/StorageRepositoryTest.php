<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryDocument;
use App\Domains\Patients\Models\PatientDocument;
use App\Domains\Storage\Models\FileUsage;
use App\Domains\Storage\Interface\Repositories\IStorageRepository;
use App\Domains\Storage\Repositories\StorageRepository;
use Illuminate\Support\Facades\DB;

it('reads used bytes from file_usage by therapist user id', function (): void {
    $therapist = makeTherapistProfile();
    $patientUser = \App\Domains\Users\Models\User::factory()->patient()->create();

    FileUsage::query()->create([
        'user_id' => $patientUser->id,
        'uploaded_by' => $therapist->user_id,
        'source_type' => 'patient_document',
        'source_id' => 1,
        'file_name' => 'a.pdf',
        'file_size' => 1500,
        'file_path' => 'patients/1/a.pdf',
    ]);

    DB::table('therapist_profiles')->where('id', $therapist->id)->update([
        'storage_used_bytes' => 999999,
    ]);

    expect(app(IStorageRepository::class)->getUsedBytes((int) $therapist->id))->toBe(1500);
});

it('counts both patient_document and injury_documents in getFileCount', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);

    PatientDocument::query()->create([
        'user_id' => $patient->user_id,
        'uploaded_by' => $therapist->user_id,
        'file_path' => 'patients/1/2/a.pdf',
        'file_name' => 'a.pdf',
        'file_type' => 'pdf',
        'file_size' => 1024,
        'formatted_file_size' => '1.00 KB',
        'file_hash' => hash('sha256', 'a'),
        'category' => null,
    ]);

    InjuryDocument::query()->create([
        'injury_id' => $case->id,
        'uploaded_by' => $therapist->user_id,
        'file_path' => 'cases/1/2/3/b.pdf',
        'file_name' => 'b.pdf',
        'file_type' => 'pdf',
        'file_size' => 2048,
        'formatted_file_size' => '2.00 KB',
        'file_hash' => hash('sha256', 'b'),
        'category' => null,
    ]);

    expect(app(IStorageRepository::class)->getFileCount((int) $therapist->id))->toBe(2);
});

it('calculates actual used bytes from both document tables', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);

    PatientDocument::query()->create([
        'user_id' => $patient->user_id,
        'uploaded_by' => $therapist->user_id,
        'file_path' => 'patients/1/2/a.pdf',
        'file_name' => 'a.pdf',
        'file_type' => 'pdf',
        'file_size' => 1000,
        'formatted_file_size' => '1000 B',
        'file_hash' => hash('sha256', 'a'),
        'category' => null,
    ]);

    InjuryDocument::query()->create([
        'injury_id' => $case->id,
        'uploaded_by' => $therapist->user_id,
        'file_path' => 'cases/1/2/3/b.pdf',
        'file_name' => 'b.pdf',
        'file_type' => 'pdf',
        'file_size' => 500,
        'formatted_file_size' => '500 B',
        'file_hash' => hash('sha256', 'b'),
        'category' => null,
    ]);

    expect(app(StorageRepository::class)->calculateActualUsedBytes((int) $therapist->id))->toBe(1500);
});

it('returns aggregate system stats', function (): void {
    $therapistA = makeTherapistProfile();
    $therapistB = makeTherapistProfile();

    DB::table('therapist_profiles')->where('id', $therapistA->id)->update([
        'storage_used_bytes' => 5 * 1024 * 1024 * 1024,
        'max_storage' => 5120,
    ]);

    DB::table('therapist_profiles')->where('id', $therapistB->id)->update([
        'storage_used_bytes' => 4 * 1024 * 1024 * 1024,
        'max_storage' => 5120,
    ]);

    $stats = app(IStorageRepository::class)->getSystemStats();

    expect($stats['total_therapists'])->toBeGreaterThanOrEqual(2)
        ->and($stats['total_used_bytes'])->toBeGreaterThanOrEqual(9 * 1024 * 1024 * 1024)
        ->and($stats['at_limit_count'])->toBeGreaterThanOrEqual(1);
});

it('lists therapists ordered by used_percent descending', function (): void {
    $low = makeTherapistProfile();
    $high = makeTherapistProfile();

    DB::table('therapist_profiles')->where('id', $low->id)->update([
        'storage_used_bytes' => 100 * 1024 * 1024,
        'max_storage' => 5120,
    ]);

    DB::table('therapist_profiles')->where('id', $high->id)->update([
        'storage_used_bytes' => 4 * 1024 * 1024 * 1024,
        'max_storage' => 5120,
    ]);

    $paginator = app(IStorageRepository::class)->listWithUsage('', 50);
    $ids = $paginator->getCollection()->pluck('id')->map(fn ($id): int => (int) $id)->all();

    expect(array_search((int) $high->id, $ids, true))->toBeLessThan(array_search((int) $low->id, $ids, true));
});
