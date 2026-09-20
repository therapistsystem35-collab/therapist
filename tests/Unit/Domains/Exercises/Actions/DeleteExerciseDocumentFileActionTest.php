<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Exercises\Actions\DeleteExerciseDocumentFileAction;
use App\Domains\Exercises\DTO\DeleteExerciseDocumentData;
use App\Domains\Exercises\Models\Exercise;
use App\Domains\Exercises\Models\ExerciseDocument;
use App\Domains\Exercises\Models\ExerciseImage;
use App\Domains\Exercises\Support\AdminExerciseLibraryStatsCache;
use App\Domains\Storage\Models\FileUsage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

it('deletes an unreferenced exercise document object', function (): void {
    Storage::fake('r2');

    $therapist = makeTherapistProfile();
    $exercise = Exercise::query()->create([
        'user_id' => $therapist->user_id,
        'name' => 'Cleanup Exercise',
        'is_default' => false,
        'is_active' => true,
    ]);
    $path = 'exercises/'.$therapist->user_id.'/'.$exercise->id.'/cleanup.pdf';
    Storage::disk('r2')->put($path, 'exercise-document', 'private');

    $document = ExerciseDocument::query()->create([
        'exercise_id' => $exercise->id,
        'uploaded_by' => $therapist->user_id,
        'file_path' => $path,
        'file_name' => 'cleanup.pdf',
        'file_type' => 'pdf',
        'file_size' => 17,
        'category' => 'pdf',
    ]);
    FileUsage::query()->create([
        'user_id' => $therapist->user_id,
        'uploaded_by' => $therapist->user_id,
        'source_type' => 'exercise_document',
        'source_id' => (int) $document->id,
        'file_name' => 'cleanup.pdf',
        'file_size' => 17,
        'file_path' => $path,
    ]);
    DB::table('therapist_profiles')
        ->where('id', $therapist->id)
        ->update(['storage_used_bytes' => 17]);
    Cache::put("therapist:{$therapist->id}:storage_used_bytes", 17, 60);
    Cache::put('admin:storage:stats', ['total_used_bytes' => 17], 60);
    Cache::put('admin:storage:therapists_usage', collect([]), 60);
    Cache::put(AdminExerciseLibraryStatsCache::KEY, [
        'total' => 1,
        'active' => 1,
        'inactive' => 0,
        'default_library' => 0,
        'with_images' => 0,
        'without_images' => 1,
    ], 60);

    app(DeleteExerciseDocumentFileAction::class)->execute(new DeleteExerciseDocumentData(
        documentId: (int) $document->id,
        deletedBy: (int) $therapist->user_id,
    ));

    expect(ExerciseDocument::query()->find($document->id))->toBeNull()
        ->and(FileUsage::query()->where('source_type', 'exercise_document')->where('source_id', $document->id)->exists())->toBeFalse()
        ->and((int) DB::table('therapist_profiles')->where('id', $therapist->id)->value('storage_used_bytes'))->toBe(0)
        ->and(Cache::has("therapist:{$therapist->id}:storage_used_bytes"))->toBeFalse()
        ->and(Cache::has('admin:storage:stats'))->toBeFalse()
        ->and(Cache::has('admin:storage:therapists_usage'))->toBeFalse()
        ->and(Cache::has(AdminExerciseLibraryStatsCache::KEY))->toBeFalse();
    Storage::disk('r2')->assertMissing($path);
});

it('keeps an exercise document object while the legacy image table references its path', function (): void {
    Storage::fake('r2');

    $therapist = makeTherapistProfile();
    $exercise = Exercise::query()->create([
        'user_id' => $therapist->user_id,
        'name' => 'Migrated Exercise Image',
        'is_default' => false,
        'is_active' => true,
    ]);
    $path = 'exercises/'.$therapist->user_id.'/'.$exercise->id.'/shared.png';
    Storage::disk('r2')->put($path, 'shared-image', 'private');

    $document = ExerciseDocument::query()->create([
        'exercise_id' => $exercise->id,
        'uploaded_by' => $therapist->user_id,
        'file_path' => $path,
        'file_name' => 'shared.png',
        'file_type' => 'png',
        'file_size' => 12,
        'category' => 'image',
    ]);
    FileUsage::query()->create([
        'user_id' => $therapist->user_id,
        'uploaded_by' => $therapist->user_id,
        'source_type' => 'exercise_document',
        'source_id' => (int) $document->id,
        'file_name' => 'shared.png',
        'file_size' => 12,
        'file_path' => $path,
    ]);
    DB::table('therapist_profiles')
        ->where('id', $therapist->id)
        ->update(['storage_used_bytes' => 12]);
    Cache::put("therapist:{$therapist->id}:storage_used_bytes", 12, 60);
    Cache::put('admin:storage:stats', ['total_used_bytes' => 12], 60);
    Cache::put('admin:storage:therapists_usage', collect([]), 60);
    $legacyImage = ExerciseImage::query()->create([
        'exercise_id' => $exercise->id,
        'image_url' => $path,
        'order_idx' => 1,
    ]);

    app(DeleteExerciseDocumentFileAction::class)->execute(new DeleteExerciseDocumentData(
        documentId: (int) $document->id,
        deletedBy: (int) $therapist->user_id,
    ));

    expect(ExerciseDocument::query()->find($document->id))->toBeNull()
        ->and(ExerciseImage::query()->find($legacyImage->id))->not->toBeNull()
        ->and(FileUsage::query()->where('source_type', 'exercise_document')->where('source_id', $document->id)->exists())->toBeFalse()
        ->and((int) DB::table('therapist_profiles')->where('id', $therapist->id)->value('storage_used_bytes'))->toBe(0)
        ->and(Cache::has("therapist:{$therapist->id}:storage_used_bytes"))->toBeFalse()
        ->and(Cache::has('admin:storage:stats'))->toBeFalse()
        ->and(Cache::has('admin:storage:therapists_usage'))->toBeFalse();
    Storage::disk('r2')->assertExists($path);
});

it('finalizes storage accounting when R2 deletion fails', function (): void {
    $therapist = makeTherapistProfile();
    $exercise = Exercise::query()->create([
        'user_id' => $therapist->user_id,
        'name' => 'Failure Exercise',
        'is_default' => false,
        'is_active' => true,
    ]);
    $path = 'exercises/failure/delete-me.pdf';

    $document = ExerciseDocument::query()->create([
        'exercise_id' => $exercise->id,
        'uploaded_by' => $therapist->user_id,
        'file_path' => $path,
        'file_name' => 'delete-me.pdf',
        'file_type' => 'pdf',
        'file_size' => 44,
        'category' => 'pdf',
    ]);
    FileUsage::query()->create([
        'user_id' => $therapist->user_id,
        'uploaded_by' => $therapist->user_id,
        'source_type' => 'exercise_document',
        'source_id' => (int) $document->id,
        'file_name' => 'delete-me.pdf',
        'file_size' => 44,
        'file_path' => $path,
    ]);
    DB::table('therapist_profiles')
        ->where('id', $therapist->id)
        ->update(['storage_used_bytes' => 100]);
    Cache::put("therapist:{$therapist->id}:storage_used_bytes", 100, 60);
    Cache::put('admin:storage:stats', ['total_used_bytes' => 100], 60);
    Cache::put('admin:storage:therapists_usage', collect([]), 60);

    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('exists')->once()->with($path)->andReturnTrue();
    $disk->shouldReceive('delete')->once()->with($path)->andThrow(new RuntimeException('R2 delete failed'));
    Storage::shouldReceive('disk')->once()->with('r2')->andReturn($disk);

    $logs = listenForLogEntries();

    app(DeleteExerciseDocumentFileAction::class)->execute(new DeleteExerciseDocumentData(
        documentId: (int) $document->id,
        deletedBy: (int) $therapist->user_id,
    ));

    assertLogged($logs, 'storage.r2_delete_failed', 'error');
    assertSystemErrorRecorded('storage.r2_delete_failed');

    expect(ExerciseDocument::query()->find($document->id))->toBeNull()
        ->and(FileUsage::query()->where('source_type', 'exercise_document')->where('source_id', $document->id)->exists())->toBeFalse()
        ->and((int) DB::table('therapist_profiles')->where('id', $therapist->id)->value('storage_used_bytes'))->toBe(56)
        ->and(Cache::has("therapist:{$therapist->id}:storage_used_bytes"))->toBeFalse()
        ->and(Cache::has('admin:storage:stats'))->toBeFalse()
        ->and(Cache::has('admin:storage:therapists_usage'))->toBeFalse()
        ->and(AuditLog::query()
            ->where('action', 'storage.r2_delete_failed')
            ->where('entity_id', $document->id)
            ->exists())->toBeTrue();
});
