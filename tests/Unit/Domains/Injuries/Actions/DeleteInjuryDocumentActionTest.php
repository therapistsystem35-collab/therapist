<?php

declare(strict_types=1);

use App\Domains\Injuries\Actions\DeleteInjuryDocumentAction;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryDocument;
use Illuminate\Support\Facades\DB;

it('removes the injury document from the database', function () {
    $case = Injury::factory()->create();
    $document = InjuryDocument::query()->create([
        'injury_id' => $case->id,
        'uploaded_by' => $case->therapist_id,
        'file_url' => '/files/remove.pdf',
        'file_name' => 'remove.pdf',
        'file_type' => 'application/pdf',
        'category' => null,
    ]);

    app(DeleteInjuryDocumentAction::class)->execute($document);

    expect(DB::table('injury_documents')->where('id', $document->id)->exists())->toBeFalse();
});
