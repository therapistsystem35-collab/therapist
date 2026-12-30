<?php

declare(strict_types=1);

namespace App\Domains\AssessmentDictionary\Actions;

use App\Domains\AssessmentDictionary\Models\AssessmentCategory;
use App\Domains\AssessmentDictionary\Repositories\AssessmentDictionaryRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deletes an empty category. One that still holds subcategories or files is refused with a message saying what to
 * move or delete first (the database refuses it too).
 */
final class DeleteAssessmentCategoryAction
{
    public function __construct(private readonly AssessmentDictionaryRepository $repository) {}

    public function execute(AssessmentCategory $category): void
    {
        DB::transaction(function () use ($category): void {
            $this->repository->lockCategory((int) $category->id);
            $fresh = $this->repository->findCategory((int) $category->id);

            $message = self::blockedMessage((int) $fresh->children_count, (int) $fresh->files_count);
            if ($message !== null) {
                throw ValidationException::withMessages(['category' => $message]);
            }

            $fresh->deleteOrFail();
        });
    }

    /** Why a category cannot be deleted, or null when it is empty. */
    public static function blockedMessage(int $subcategories, int $files): ?string
    {
        $parts = [];
        if ($subcategories > 0) {
            $parts[] = sprintf('%d %s', $subcategories, $subcategories === 1 ? 'subcategory' : 'subcategories');
        }
        if ($files > 0) {
            $parts[] = sprintf('%d %s', $files, $files === 1 ? 'file' : 'files');
        }

        return $parts === []
            ? null
            : sprintf('This category still holds %s. Move or delete them first.', implode(' and ', $parts));
    }
}
