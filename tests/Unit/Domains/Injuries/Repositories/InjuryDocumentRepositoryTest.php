<?php

declare(strict_types=1);

use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryDocument;
use App\Domains\Injuries\Repositories\InjuryDocumentRepository;

it('does not list documents belonging to another case', function () {
    $case1 = Injury::factory()->create();
    $case2 = Injury::factory()->create();
    $document = InjuryDocument::query()->create([
        'injury_id' => $case1->id,
        'uploaded_by' => $case1->therapist_id,
        'file_path' => '/a.pdf',
        'file_name' => 'a.pdf',
        'file_type' => 'application/pdf',
        'category' => null,
    ]);

    $results = app(InjuryDocumentRepository::class)->listForCase((int) $case2->id);

    expect($results->pluck('id'))->not->toContain($document->id);
});

it('returns documents for the correct case', function () {
    $case = Injury::factory()->create();
    $document = InjuryDocument::query()->create([
        'injury_id' => $case->id,
        'uploaded_by' => $case->therapist_id,
        'file_path' => '/b.pdf',
        'file_name' => 'b.pdf',
        'file_type' => 'application/pdf',
        'category' => null,
    ]);

    $results = app(InjuryDocumentRepository::class)->listForCase((int) $case->id);

    expect($results->pluck('id'))->toContain($document->id);
});

it('listForCase caps at CASE_LIST_MAX newest documents', function () {
    $case = Injury::factory()->create();
    $max = InjuryDocumentRepository::CASE_LIST_MAX;

    for ($i = 0; $i < $max + 5; $i++) {
        InjuryDocument::query()->create([
            'injury_id' => $case->id,
            'uploaded_by' => $case->therapist_id,
            'file_path' => "/doc-{$i}.pdf",
            'file_name' => "doc-{$i}.pdf",
            'file_type' => 'application/pdf',
            'category' => null,
            'created_at' => now()->subMinutes($max + 5 - $i),
            'updated_at' => now()->subMinutes($max + 5 - $i),
        ]);
    }

    $results = app(InjuryDocumentRepository::class)->listForCase((int) $case->id);

    expect($results)->toHaveCount($max);
});

it('returns null when document id does not exist', function () {
    expect(app(InjuryDocumentRepository::class)->findById(999999))->toBeNull();
});
