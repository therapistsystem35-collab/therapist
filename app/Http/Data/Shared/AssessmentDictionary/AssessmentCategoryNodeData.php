<?php

declare(strict_types=1);

namespace App\Http\Data\Shared\AssessmentDictionary;

use App\Core\Support\EncryptedId;
use App\Domains\AssessmentDictionary\Models\AssessmentCategory;
use App\Domains\AssessmentDictionary\Support\AssessmentCategoryKey;
use Spatie\LaravelData\Attributes\MapOutputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * One category of the assessment dictionary, flat. `id` / `parent_id` are EncryptedId strings for API calls; they
 * differ on every encoding, so the client links the tree, and keeps the open folder in the URL, by the stable `key` /
 * `parent_key` (null = top level). The counts are the category's own (direct) files and subcategories.
 */
#[MapOutputName(SnakeCaseMapper::class)]
final class AssessmentCategoryNodeData extends Data
{
    public function __construct(
        public string $id,
        public string $key,
        public string $name,
        public ?string $parentId,
        public ?string $parentKey,
        public int $sortOrder,
        public int $filesCount,
        public int $childrenCount,
    ) {}

    public static function forCategory(AssessmentCategory $category): self
    {
        return new self(
            id: EncryptedId::encode((int) $category->id),
            key: AssessmentCategoryKey::make((int) $category->id),
            name: (string) $category->name,
            parentId: $category->parent_id === null ? null : EncryptedId::encode((int) $category->parent_id),
            parentKey: $category->parent_id === null ? null : AssessmentCategoryKey::make((int) $category->parent_id),
            sortOrder: (int) $category->sort_order,
            filesCount: (int) ($category->files_count ?? 0),
            childrenCount: (int) ($category->children_count ?? 0),
        );
    }
}
