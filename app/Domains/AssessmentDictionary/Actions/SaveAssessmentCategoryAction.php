<?php

declare(strict_types=1);

namespace App\Domains\AssessmentDictionary\Actions;

use App\Domains\AssessmentDictionary\Models\AssessmentCategory;
use App\Domains\AssessmentDictionary\Repositories\AssessmentDictionaryRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates a category, or renames and moves one. A category can never sit under itself or one of its own
 * subcategories; the categories stay locked while that is checked, so two moves at once cannot build a loop.
 * A category that changes parent goes to the end of its new siblings.
 */
final class SaveAssessmentCategoryAction
{
    public function __construct(private readonly AssessmentDictionaryRepository $repository) {}

    public function execute(?AssessmentCategory $category, string $name, ?int $parentId): AssessmentCategory
    {
        return DB::transaction(function () use ($category, $name, $parentId): AssessmentCategory {
            $tree = $this->repository->tree(lock: true);

            if ($parentId !== null && ! $tree->has($parentId)) {
                throw ValidationException::withMessages(['parent_id' => 'The parent category no longer exists.']);
            }

            if ($category !== null && $tree->wouldCycle((int) $category->id, $parentId)) {
                throw ValidationException::withMessages(['parent_id' => $parentId === (int) $category->id
                    ? 'A category cannot be its own parent.'
                    : 'A category cannot be moved under one of its own subcategories.']);
            }

            $record = $category ?? new AssessmentCategory;
            $moved = $category === null || $category->parent_id !== $parentId;

            $record->name = trim($name);
            $record->parent_id = $parentId;
            if ($moved) {
                $record->sort_order = $this->repository->nextCategorySortOrder($parentId);
            }
            $record->save();

            return $record;
        });
    }
}
