<?php

declare(strict_types=1);

use App\Domains\Injuries\Actions\DeleteInjuryDocumentAction;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryDocument;
use App\Domains\Storage\Models\FileUsage;
use App\Domains\System_Loggings\Models\AuditLog;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Psr\Log\LoggerInterface;

it('removes the injury document from the database', function () {
    Storage::fake('r2');

    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);

    $path = 'cases/'.$therapist->id.'/'.$patient->id.'/'.$case->id.'/remove.pdf';
    Storage::disk('r2')->put($path, 'remove-content', 'private');

    $document = InjuryDocument::query()->create([
        'injury_id' => $case->id,
        'uploaded_by' => $therapist->user_id,
        'file_path' => $path,
        'file_name' => 'remove.pdf',
        'file_type' => 'application/pdf',
        'file_size' => 256,
        'formatted_file_size' => '256 B',
        'file_hash' => hash('sha256', 'remove-content'),
        'category' => null,
    ]);
    FileUsage::query()->create([
        'user_id' => $patient->user_id,
        'uploaded_by' => $therapist->user_id,
        'source_type' => 'injury_document',
        'source_id' => (int) $document->id,
        'file_name' => 'remove.pdf',
        'file_size' => 256,
        'file_path' => $path,
    ]);
    DB::table('therapist_profiles')
        ->where('id', $therapist->id)
        ->update(['storage_used_bytes' => 256]);
    Cache::put("therapist:{$therapist->id}:storage_used_bytes", 256, 60);
    Cache::put('admin:storage:stats', ['total_used_bytes' => 256], 60);
    Cache::put('admin:storage:therapists_usage', collect([]), 60);

    app(DeleteInjuryDocumentAction::class)->execute(
        documentId: (int) $document->id,
        therapistProfileId: (int) $therapist->id,
    );

    expect(DB::table('injury_documents')->where('id', $document->id)->exists())->toBeFalse();
    expect(FileUsage::query()->where('source_type', 'injury_document')->where('source_id', $document->id)->exists())->toBeFalse()
        ->and((int) DB::table('therapist_profiles')->where('id', $therapist->id)->value('storage_used_bytes'))->toBe(0)
        ->and(Cache::has("therapist:{$therapist->id}:storage_used_bytes"))->toBeFalse()
        ->and(Cache::has('admin:storage:stats'))->toBeFalse()
        ->and(Cache::has('admin:storage:therapists_usage'))->toBeFalse();
    Storage::disk('r2')->assertMissing($path);
});

it('does not delete R2 file when another therapists document shares the same file_path', function (): void {
    Storage::fake('r2');

    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $otherTherapist = makeTherapistProfile();
    $otherPatient = makePatient((int) $otherTherapist->user_id);
    $otherCase = Injury::factory()->create([
        'user_id' => $otherPatient->user_id,
        'therapist_id' => $otherTherapist->user_id,
    ]);

    $path = 'cases/'.$therapist->id.'/'.$patient->id.'/'.$case->id.'/shared.pdf';
    Storage::disk('r2')->put($path, 'shared', 'private');

    $shared = [
        'file_path' => $path,
        'file_type' => 'pdf',
        'file_size' => 128,
        'formatted_file_size' => '128 B',
        'file_hash' => hash('sha256', 'shared'),
        'category' => null,
    ];

    $first = InjuryDocument::query()->create([
        ...$shared,
        'injury_id' => $case->id,
        'uploaded_by' => $therapist->user_id,
        'file_name' => 'first.pdf',
    ]);
    FileUsage::query()->create([
        'user_id' => $patient->user_id,
        'uploaded_by' => $therapist->user_id,
        'source_type' => 'injury_document',
        'source_id' => (int) $first->id,
        'file_name' => 'first.pdf',
        'file_size' => 128,
        'file_path' => $path,
    ]);
    DB::table('therapist_profiles')
        ->where('id', $therapist->id)
        ->update(['storage_used_bytes' => 128]);
    Cache::put("therapist:{$therapist->id}:storage_used_bytes", 128, 60);
    Cache::put('admin:storage:stats', ['total_used_bytes' => 128], 60);
    Cache::put('admin:storage:therapists_usage', collect([]), 60);

    $second = InjuryDocument::query()->create([
        ...$shared,
        'injury_id' => $otherCase->id,
        'uploaded_by' => $otherTherapist->user_id,
        'file_name' => 'second.pdf',
    ]);

    app(DeleteInjuryDocumentAction::class)->execute(
        documentId: (int) $first->id,
        therapistProfileId: (int) $therapist->id,
    );

    Storage::disk('r2')->assertExists($path);
    expect(InjuryDocument::query()->find($second->id))->not->toBeNull()
        ->and(FileUsage::query()->where('source_type', 'injury_document')->where('source_id', $first->id)->exists())->toBeFalse()
        ->and((int) DB::table('therapist_profiles')->where('id', $therapist->id)->value('storage_used_bytes'))->toBe(0)
        ->and(Cache::has("therapist:{$therapist->id}:storage_used_bytes"))->toBeFalse()
        ->and(Cache::has('admin:storage:stats'))->toBeFalse()
        ->and(Cache::has('admin:storage:therapists_usage'))->toBeFalse();
});

it('finalizes storage accounting when R2 deletion fails', function (): void {
    $therapist = makeTherapistProfile();
    $patient = makePatient((int) $therapist->user_id);
    $case = Injury::factory()->create([
        'user_id' => $patient->user_id,
        'therapist_id' => $therapist->user_id,
    ]);
    $path = 'cases/failure/delete-me.pdf';

    $document = InjuryDocument::query()->create([
        'injury_id' => $case->id,
        'uploaded_by' => $therapist->user_id,
        'file_path' => $path,
        'file_name' => 'delete-me.pdf',
        'file_type' => 'pdf',
        'file_size' => 300,
        'formatted_file_size' => '300 B',
        'file_hash' => hash('sha256', 'delete-me'),
        'category' => null,
    ]);
    FileUsage::query()->create([
        'user_id' => $patient->user_id,
        'uploaded_by' => $therapist->user_id,
        'source_type' => 'injury_document',
        'source_id' => (int) $document->id,
        'file_name' => 'delete-me.pdf',
        'file_size' => 300,
        'file_path' => $path,
    ]);
    DB::table('therapist_profiles')
        ->where('id', $therapist->id)
        ->update(['storage_used_bytes' => 900]);
    Cache::put("therapist:{$therapist->id}:storage_used_bytes", 900, 60);
    Cache::put('admin:storage:stats', ['total_used_bytes' => 900], 60);
    Cache::put('admin:storage:therapists_usage', collect([]), 60);

    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('exists')->once()->with($path)->andReturnTrue();
    $disk->shouldReceive('delete')->once()->with($path)->andThrow(new RuntimeException('R2 delete failed'));
    Storage::shouldReceive('disk')->once()->with('r2')->andReturn($disk);

    $logger = Mockery::mock(LoggerInterface::class);
    $logger->shouldReceive('error')->once()->with('storage.r2_delete_failed', Mockery::type('array'));
    Log::shouldReceive('channel')->once()->with('logbull')->andReturn($logger);

    app(DeleteInjuryDocumentAction::class)->execute(
        documentId: (int) $document->id,
        therapistProfileId: (int) $therapist->id,
    );

    expect(InjuryDocument::query()->find($document->id))->toBeNull()
        ->and(FileUsage::query()->where('source_type', 'injury_document')->where('source_id', $document->id)->exists())->toBeFalse()
        ->and((int) DB::table('therapist_profiles')->where('id', $therapist->id)->value('storage_used_bytes'))->toBe(600)
        ->and(Cache::has("therapist:{$therapist->id}:storage_used_bytes"))->toBeFalse()
        ->and(Cache::has('admin:storage:stats'))->toBeFalse()
        ->and(Cache::has('admin:storage:therapists_usage'))->toBeFalse()
        ->and(AuditLog::query()
            ->where('action', 'storage.r2_delete_failed')
            ->where('entity_id', $document->id)
            ->exists())->toBeTrue();
});
