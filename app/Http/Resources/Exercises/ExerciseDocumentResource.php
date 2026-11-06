<?php

declare(strict_types=1);

namespace App\Http\Resources\Exercises;

use App\Core\Support\EncryptedId;
use App\Domains\Exercises\Models\ExerciseDocument;
use App\Domains\Exercises\Services\ExerciseDocumentService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One attachment of an exercise on the admin and physio details pages, with a short-lived URL.
 *
 * @property ExerciseDocument $resource
 */
final class ExerciseDocumentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $document = $this->resource;
        $category = $document->resolvedCategory();

        return [
            'id' => EncryptedId::encode((int) $document->id),
            'url' => app(ExerciseDocumentService::class)->temporaryUrl($document, $category !== 'image'),
            'file_name' => (string) ($document->file_name ?? 'Attachment'),
            'file_type' => (string) $document->file_type,
            'file_size' => (string) ($document->formatted_file_size ?? ''),
            'category' => $category,
            'is_image' => $category === 'image',
            'is_pdf' => $category === 'pdf',
        ];
    }
}
