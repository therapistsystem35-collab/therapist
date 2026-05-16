<?php

declare(strict_types=1);

use App\Domains\Injuries\Actions\UploadInjuryDocumentAction;
use App\Domains\Injuries\DTO\UploadInjuryDocumentData;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryDocument;
use Illuminate\Support\Facades\DB;

it('creates an injury document with correct fields', function () {
    $case = Injury::factory()->create();
    $therapist = makeTherapistProfile();

    $data = new UploadInjuryDocumentData(
        injuryId: (int) $case->id,
        uploadedBy: (int) $therapist->user_id,
        fileUrl: '/storage/reports/mri.pdf',
        fileName: 'mri.pdf',
        fileType: 'application/pdf',
        category: 'imaging',
    );

    $document = app(UploadInjuryDocumentAction::class)->execute($data);

    expect($document)->toBeInstanceOf(InjuryDocument::class)
        ->and($document->file_name)->toBe('mri.pdf')
        ->and($document->injury_id)->toBe($case->id);
});

it('persists the injury document in the database', function () {
    $case = Injury::factory()->create();

    $data = new UploadInjuryDocumentData(
        injuryId: (int) $case->id,
        uploadedBy: (int) $case->therapist_id,
        fileUrl: '/files/doc.pdf',
        fileName: 'doc.pdf',
        fileType: 'application/pdf',
        category: null,
    );

    $document = app(UploadInjuryDocumentAction::class)->execute($data);

    expect(DB::table('injury_documents')->where('id', $document->id)->exists())->toBeTrue();
});

it('returns an InjuryDocument model instance', function () {
    $case = Injury::factory()->create();

    $data = new UploadInjuryDocumentData(
        injuryId: (int) $case->id,
        uploadedBy: (int) $case->therapist_id,
        fileUrl: '/files/x.pdf',
        fileName: 'x.pdf',
        fileType: 'application/pdf',
        category: null,
    );

    expect(app(UploadInjuryDocumentAction::class)->execute($data))->toBeInstanceOf(InjuryDocument::class);
});
