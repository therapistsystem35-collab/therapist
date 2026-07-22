<?php

declare(strict_types=1);

use App\Domains\Injuries\Actions\DeleteInjuryDocumentAction;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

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

    app(DeleteInjuryDocumentAction::class)->execute(
        documentId: (int) $document->id,
        therapistProfileId: (int) $therapist->id,
    );

    expect(DB::table('injury_documents')->where('id', $document->id)->exists())->toBeFalse();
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
    expect(InjuryDocument::query()->find($second->id))->not->toBeNull();
});
