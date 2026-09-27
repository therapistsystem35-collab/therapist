<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Domains\Exercises\Models\ExerciseDocument;
use App\Domains\Exercises\Services\ExerciseDocumentService;

/**
 * Shared document-row mapping for Admin + Physio exercise detail pages.
 */
trait MapsExerciseDocumentRows
{
    /**
     * @param  iterable<int, ExerciseDocument>  $documents
     * @return list<array<string, mixed>>
     */
    protected function mapExerciseDocuments(iterable $documents): array
    {
        $rows = [];
        $documentService = app(ExerciseDocumentService::class);

        foreach ($documents as $document) {
            $resolvedCategory = $document->resolvedCategory();

            $rows[] = [
                'id' => (int) $document->id,
                'url' => $documentService->temporaryUrl($document, $resolvedCategory !== 'image'),
                'file_name' => (string) ($document->file_name ?? 'Attachment'),
                'file_type' => (string) $document->file_type,
                'file_size' => (string) ($document->formatted_file_size ?? ''),
                'category' => $resolvedCategory,
                'is_image' => $resolvedCategory === 'image',
                'is_pdf' => $resolvedCategory === 'pdf',
            ];
        }

        return $rows;
    }
}
