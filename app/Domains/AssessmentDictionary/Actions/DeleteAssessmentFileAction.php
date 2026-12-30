<?php

declare(strict_types=1);

namespace App\Domains\AssessmentDictionary\Actions;

use App\Domains\AssessmentDictionary\Models\AssessmentFile;
use App\Domains\AssessmentDictionary\Support\AssessmentDictionaryStorage;
use Illuminate\Support\Facades\DB;

/** Deletes a document's record, then (once that has committed) its stored object. */
final class DeleteAssessmentFileAction
{
    public function execute(AssessmentFile $file): void
    {
        DB::transaction(static function () use ($file): void {
            $path = $file->file_path;
            $file->deleteOrFail();
            AssessmentDictionaryStorage::deleteAfterCommit($path);
        });
    }
}
