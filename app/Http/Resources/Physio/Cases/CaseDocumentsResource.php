<?php

declare(strict_types=1);

namespace App\Http\Resources\Physio\Cases;

use App\Core\Spa\DocumentTablePreview;
use App\Core\Support\DisplayDate;
use App\Core\Support\EncryptedId;
use App\Domains\Injuries\Models\Injury;
use App\Domains\Injuries\Models\InjuryDocument;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The files of one case (physio case documents page). Upload and delete answer with it too.
 *
 * @mixin Injury
 */
final class CaseDocumentsResource extends JsonResource
{
    public function __construct(Injury $case, private readonly bool $closed)
    {
        parent::__construct($case);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Injury $case */
        $case = $this->resource;

        return [
            'patient_id' => EncryptedId::encode((int) $case->patient?->id),
            'patient_name' => $case->patient?->fullName() ?? '',
            'case_id' => EncryptedId::encode((int) $case->id),
            'title' => (string) ($case->title ?? ''),
            'closed' => $this->closed,
            'documents' => $case->documents->map(static function (InjuryDocument $document): array {
                $name = (string) ($document->file_name ?? '');
                $category = $document->category;
                $extension = (string) ($document->file_type ?: pathinfo($name, PATHINFO_EXTENSION));

                return [
                    'id' => EncryptedId::encode((int) $document->id),
                    'file_name' => $name !== '' ? $name : 'Document',
                    'file_name_preview' => DocumentTablePreview::fileName($name),
                    'file_name_truncated' => DocumentTablePreview::isFileNameTruncated($name),
                    'category' => filled($category) ? (string) $category : null,
                    'category_preview' => filled($category) ? DocumentTablePreview::category((string) $category) : null,
                    'category_truncated' => DocumentTablePreview::isCategoryTruncated(is_string($category) ? $category : null),
                    'file_type' => $extension !== '' ? strtoupper($extension) : '—',
                    'size' => $document->displayFileSize(),
                    'date' => $document->created_at?->format(DisplayDate::PADDED) ?? '',
                ];
            })->values()->all(),
        ];
    }
}
