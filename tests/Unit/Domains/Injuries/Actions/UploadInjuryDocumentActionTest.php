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
        filePath: 'cases/1/2/3/report.pdf',
        fileName: 'mri.pdf',
        fileType: 'application/pdf',
        category: 'imaging',
        fileSize: 1024,
        formattedFileSize: '1.00 KB',
        fileHash: hash('sha256', 'mri-content'),
    );

    $document = app(UploadInjuryDocumentAction::class)->execute($data);

    expect($document)->toBeInstanceOf(InjuryDocument::class)
        ->and($document->file_name)->toBe('mri.pdf')
        ->and($document->injury_id)->toBe($case->id)
        ->and($document->file_path)->toBe('cases/1/2/3/report.pdf');
});

it('persists the injury document in the database', function () {
    $case = Injury::factory()->create();

    $data = new UploadInjuryDocumentData(
        injuryId: (int) $case->id,
        uploadedBy: (int) $case->therapist_id,
        filePath: 'cases/1/2/3/doc.pdf',
        fileName: 'doc.pdf',
        fileType: 'application/pdf',
        category: null,
        fileSize: 512,
        formattedFileSize: '512 B',
        fileHash: hash('sha256', 'doc-content'),
    );

    $document = app(UploadInjuryDocumentAction::class)->execute($data);

    expect(DB::table('injury_documents')->where('id', $document->id)->exists())->toBeTrue();
});

it('returns an InjuryDocument model instance', function () {
    $case = Injury::factory()->create();

    $data = new UploadInjuryDocumentData(
        injuryId: (int) $case->id,
        uploadedBy: (int) $case->therapist_id,
        filePath: 'cases/1/2/3/x.pdf',
        fileName: 'x.pdf',
        fileType: 'application/pdf',
        category: null,
        fileSize: 256,
        formattedFileSize: '256 B',
        fileHash: hash('sha256', 'x-content'),
    );

    expect(app(UploadInjuryDocumentAction::class)->execute($data))->toBeInstanceOf(InjuryDocument::class);
});
