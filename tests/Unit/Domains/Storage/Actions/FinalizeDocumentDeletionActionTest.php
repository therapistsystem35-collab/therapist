<?php

declare(strict_types=1);

use App\Domains\Storage\Actions\FinalizeDocumentDeletionAction;
use App\Domains\Storage\Models\FileUsage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

it('deletes the ledger row, decrements storage, and forgets storage caches', function (): void {
    $therapist = makeTherapistProfile();

    DB::table('therapist_profiles')
        ->where('id', $therapist->id)
        ->update(['storage_used_bytes' => 4096]);

    $fileUsage = FileUsage::query()->create([
        'user_id' => $therapist->user_id,
        'uploaded_by' => $therapist->user_id,
        'source_type' => 'patient_document',
        'source_id' => 123,
        'file_name' => 'report.pdf',
        'file_size' => 1024,
        'file_path' => 'patients/report.pdf',
    ]);

    Cache::put("therapist:{$therapist->id}:storage_used_bytes", 4096, 60);
    Cache::put('admin:storage:stats', ['total_used_bytes' => 4096], 60);
    Cache::put('admin:storage:therapists_usage', collect([(object) ['id' => $therapist->id]]), 60);

    app(FinalizeDocumentDeletionAction::class)->execute(
        'patient_document',
        123,
        (int) $therapist->id,
        1024,
    );

    expect(FileUsage::query()->find($fileUsage->id))->toBeNull()
        ->and((int) DB::table('therapist_profiles')->where('id', $therapist->id)->value('storage_used_bytes'))
        ->toBe(3072)
        ->and(Cache::has("therapist:{$therapist->id}:storage_used_bytes"))->toBeFalse()
        ->and(Cache::has('admin:storage:stats'))->toBeFalse()
        ->and(Cache::has('admin:storage:therapists_usage'))->toBeFalse();
});

it('keeps ledger cleanup and admin cache invalidation when bytes or therapist profile are missing', function (): void {
    $therapist = makeTherapistProfile();

    $fileUsage = FileUsage::query()->create([
        'user_id' => $therapist->user_id,
        'uploaded_by' => $therapist->user_id,
        'source_type' => 'injury_document',
        'source_id' => 456,
        'file_name' => 'case.pdf',
        'file_size' => 0,
        'file_path' => 'cases/case.pdf',
    ]);

    Cache::put('admin:storage:stats', ['total_used_bytes' => 1], 60);
    Cache::put('admin:storage:therapists_usage', collect([(object) ['id' => $therapist->id]]), 60);

    app(FinalizeDocumentDeletionAction::class)->execute(
        'injury_document',
        456,
        null,
        0,
    );

    expect(FileUsage::query()->find($fileUsage->id))->toBeNull()
        ->and(Cache::has('admin:storage:stats'))->toBeFalse()
        ->and(Cache::has('admin:storage:therapists_usage'))->toBeFalse();
});

it('finalizes many rows with per-therapist byte sums and distinct cache invalidation', function (): void {
    $firstTherapist = makeTherapistProfile();
    $secondTherapist = makeTherapistProfile();

    DB::table('therapist_profiles')
        ->where('id', $firstTherapist->id)
        ->update(['storage_used_bytes' => 5000]);
    DB::table('therapist_profiles')
        ->where('id', $secondTherapist->id)
        ->update(['storage_used_bytes' => 7000]);

    foreach ([11, 12] as $sourceId) {
        FileUsage::query()->create([
            'user_id' => $firstTherapist->user_id,
            'uploaded_by' => $firstTherapist->user_id,
            'source_type' => 'injury_document',
            'source_id' => $sourceId,
            'file_name' => "case-{$sourceId}.pdf",
            'file_size' => 1000,
            'file_path' => "cases/{$sourceId}.pdf",
        ]);
    }

    FileUsage::query()->create([
        'user_id' => $secondTherapist->user_id,
        'uploaded_by' => $secondTherapist->user_id,
        'source_type' => 'exercise_document',
        'source_id' => 21,
        'file_name' => 'exercise.pdf',
        'file_size' => 3000,
        'file_path' => 'exercises/21.pdf',
    ]);

    Cache::put("therapist:{$firstTherapist->id}:storage_used_bytes", 5000, 60);
    Cache::put("therapist:{$secondTherapist->id}:storage_used_bytes", 7000, 60);
    Cache::put('admin:storage:stats', ['total_used_bytes' => 12000], 60);
    Cache::put('admin:storage:therapists_usage', collect([]), 60);

    app(FinalizeDocumentDeletionAction::class)->executeMany([
        ['sourceType' => 'injury_document', 'sourceId' => 11, 'therapistProfileId' => (int) $firstTherapist->id, 'bytes' => 1200],
        ['sourceType' => 'injury_document', 'sourceId' => 12, 'therapistProfileId' => (int) $firstTherapist->id, 'bytes' => 800],
        ['sourceType' => 'exercise_document', 'sourceId' => 21, 'therapistProfileId' => (int) $secondTherapist->id, 'bytes' => 3000],
        ['sourceType' => 'patient_document', 'sourceId' => 99, 'therapistProfileId' => null, 'bytes' => 999],
    ]);

    expect(FileUsage::query()->count())->toBe(0)
        ->and((int) DB::table('therapist_profiles')->where('id', $firstTherapist->id)->value('storage_used_bytes'))
        ->toBe(3000)
        ->and((int) DB::table('therapist_profiles')->where('id', $secondTherapist->id)->value('storage_used_bytes'))
        ->toBe(4000)
        ->and(Cache::has("therapist:{$firstTherapist->id}:storage_used_bytes"))->toBeFalse()
        ->and(Cache::has("therapist:{$secondTherapist->id}:storage_used_bytes"))->toBeFalse()
        ->and(Cache::has('admin:storage:stats'))->toBeFalse()
        ->and(Cache::has('admin:storage:therapists_usage'))->toBeFalse();
});
