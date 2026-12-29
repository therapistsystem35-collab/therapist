<?php

declare(strict_types=1);

use App\Core\Audit\Models\AuditLog;
use App\Domains\Injuries\Actions\DeleteCaseAction;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryDocument;
use App\Domains\Sessions\Models\SessionDocument;
use App\Domains\Sessions\Models\WorkoutSession;
use App\Domains\Storage\Models\FileUsage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

it('deletes injury and session document objects before deleting a case', function (): void {
    Storage::fake('r2');

    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $injury = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $session = WorkoutSession::factory()->create([
        'injury_id' => $injury->id,
        'therapist_id' => $therapist->user_id,
    ]);
    $injuryPath = 'injuries/'.$therapist->user_id.'/'.$injury->id.'/case.pdf';
    $sessionPath = 'sessions/'.$therapist->user_id.'/'.$session->id.'/case.pdf';
    Storage::disk('r2')->put($injuryPath, 'injury-object', 'private');
    Storage::disk('r2')->put($sessionPath, 'session-object', 'private');

    $injuryDocument = InjuryDocument::query()->create([
        'injury_id' => $injury->id,
        'uploaded_by' => $therapist->user_id,
        'file_path' => $injuryPath,
        'file_name' => 'case.pdf',
        'file_type' => 'pdf',
        'file_size' => 200,
    ]);
    $secondInjuryDocument = InjuryDocument::query()->create([
        'injury_id' => $injury->id,
        'uploaded_by' => $therapist->user_id,
        'file_path' => $injuryPath,
        'file_name' => 'case-copy.pdf',
        'file_type' => 'pdf',
        'file_size' => 300,
    ]);
    $sessionDocument = SessionDocument::query()->create([
        'session_id' => $session->id,
        'uploaded_by' => $therapist->user_id,
        'file_url' => $sessionPath,
        'file_type' => 'pdf',
    ]);
    FileUsage::query()->create([
        'user_id' => $patient->user_id,
        'uploaded_by' => $therapist->user_id,
        'source_type' => 'injury_document',
        'source_id' => (int) $injuryDocument->id,
        'file_name' => 'case.pdf',
        'file_size' => 200,
        'file_path' => $injuryPath,
    ]);
    FileUsage::query()->create([
        'user_id' => $patient->user_id,
        'uploaded_by' => $therapist->user_id,
        'source_type' => 'injury_document',
        'source_id' => (int) $secondInjuryDocument->id,
        'file_name' => 'case-copy.pdf',
        'file_size' => 300,
        'file_path' => $injuryPath,
    ]);
    DB::table('therapist_profiles')
        ->where('id', $therapist->id)
        ->update(['storage_used_bytes' => 500]);
    Cache::put("therapist:{$therapist->id}:storage_used_bytes", 500, 60);
    Cache::put('admin:storage:stats', ['total_used_bytes' => 500], 60);
    Cache::put('admin:storage:therapists_usage', collect([]), 60);

    app(DeleteCaseAction::class)->execute((int) $injury->id);

    expect(Injury::query()->find($injury->id))->toBeNull()
        ->and(InjuryDocument::query()->find($injuryDocument->id))->toBeNull()
        ->and(InjuryDocument::query()->find($secondInjuryDocument->id))->toBeNull()
        ->and(SessionDocument::query()->find($sessionDocument->id))->toBeNull()
        ->and(FileUsage::query()->where('source_type', 'injury_document')->whereIn('source_id', [
            $injuryDocument->id,
            $secondInjuryDocument->id,
        ])->exists())->toBeFalse()
        ->and((int) DB::table('therapist_profiles')->where('id', $therapist->id)->value('storage_used_bytes'))->toBe(0)
        ->and(Cache::has("therapist:{$therapist->id}:storage_used_bytes"))->toBeFalse()
        ->and(Cache::has('admin:storage:stats'))->toBeFalse()
        ->and(Cache::has('admin:storage:therapists_usage'))->toBeFalse();
    Storage::disk('r2')->assertMissing($injuryPath);
    Storage::disk('r2')->assertMissing($sessionPath);
});

it('finalizes case document storage accounting when R2 deletion fails', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $injury = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $path = 'injuries/failure/case.pdf';

    $document = InjuryDocument::query()->create([
        'injury_id' => $injury->id,
        'uploaded_by' => $therapist->user_id,
        'file_path' => $path,
        'file_name' => 'case.pdf',
        'file_type' => 'pdf',
        'file_size' => 222,
    ]);
    FileUsage::query()->create([
        'user_id' => $patient->user_id,
        'uploaded_by' => $therapist->user_id,
        'source_type' => 'injury_document',
        'source_id' => (int) $document->id,
        'file_name' => 'case.pdf',
        'file_size' => 222,
        'file_path' => $path,
    ]);
    DB::table('therapist_profiles')
        ->where('id', $therapist->id)
        ->update(['storage_used_bytes' => 500]);
    Cache::put("therapist:{$therapist->id}:storage_used_bytes", 500, 60);
    Cache::put('admin:storage:stats', ['total_used_bytes' => 500], 60);
    Cache::put('admin:storage:therapists_usage', collect([]), 60);

    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('exists')->once()->with($path)->andReturnTrue();
    $disk->shouldReceive('delete')->once()->with($path)->andThrow(new RuntimeException('R2 delete failed'));
    Storage::shouldReceive('disk')->once()->with('r2')->andReturn($disk);

    $logs = listenForLogEntries();

    app(DeleteCaseAction::class)->execute((int) $injury->id);

    assertLogged($logs, 'storage.r2_delete_failed', 'error');
    assertSystemErrorRecorded('storage.r2_delete_failed');

    expect(Injury::query()->find($injury->id))->toBeNull()
        ->and(InjuryDocument::query()->find($document->id))->toBeNull()
        ->and(FileUsage::query()->where('source_type', 'injury_document')->where('source_id', $document->id)->exists())->toBeFalse()
        ->and((int) DB::table('therapist_profiles')->where('id', $therapist->id)->value('storage_used_bytes'))->toBe(278)
        ->and(Cache::has("therapist:{$therapist->id}:storage_used_bytes"))->toBeFalse()
        ->and(Cache::has('admin:storage:stats'))->toBeFalse()
        ->and(Cache::has('admin:storage:therapists_usage'))->toBeFalse()
        ->and(AuditLog::query()
            ->where('action', 'storage.r2_delete_failed')
            ->where('entity_id', $injury->id)
            ->exists())->toBeTrue();
});

it('keeps every row and object when the case delete fails half way', function (): void {
    Storage::fake('r2');

    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $injury = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $path = 'injuries/'.$therapist->user_id.'/'.$injury->id.'/keep.pdf';
    Storage::disk('r2')->put($path, 'injury-object', 'private');

    $document = InjuryDocument::query()->create([
        'injury_id' => $injury->id,
        'uploaded_by' => $therapist->user_id,
        'file_path' => $path,
        'file_name' => 'keep.pdf',
        'file_type' => 'pdf',
        'file_size' => 400,
    ]);
    FileUsage::query()->create([
        'user_id' => $patient->user_id,
        'uploaded_by' => $therapist->user_id,
        'source_type' => 'injury_document',
        'source_id' => (int) $document->id,
        'file_name' => 'keep.pdf',
        'file_size' => 400,
        'file_path' => $path,
    ]);
    DB::table('therapist_profiles')->where('id', $therapist->id)->update(['storage_used_bytes' => 400]);

    // The last step (the case row itself) fails after the documents, ledger and counter were changed.
    Injury::deleting(static function (): never {
        throw new RuntimeException('case delete failed');
    });

    expect(fn () => app(DeleteCaseAction::class)->execute((int) $injury->id))
        ->toThrow(RuntimeException::class, 'case delete failed');

    expect(Injury::query()->find($injury->id))->not->toBeNull()
        ->and(InjuryDocument::query()->find($document->id))->not->toBeNull()
        ->and(FileUsage::query()->where('source_type', 'injury_document')->where('source_id', $document->id)->exists())->toBeTrue()
        ->and((int) DB::table('therapist_profiles')->where('id', $therapist->id)->value('storage_used_bytes'))->toBe(400);
    Storage::disk('r2')->assertExists($path);
});
