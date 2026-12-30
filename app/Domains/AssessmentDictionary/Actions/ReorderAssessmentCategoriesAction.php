<?php

declare(strict_types=1);

namespace App\Domains\AssessmentDictionary\Actions;

use App\Domains\AssessmentDictionary\Repositories\AssessmentDictionaryRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Saves sibling categories in the given order; the position becomes their sort order. */
final class ReorderAssessmentCategoriesAction
{
    public function __construct(private readonly AssessmentDictionaryRepository $repository) {}

    /** @param list<int> $ids */
    public function execute(array $ids): void
    {
        $ids = array_values(array_unique($ids));

        DB::transaction(function () use ($ids): void {
            $categories = $this->repository->categoriesById($ids);

            if ($categories->count() !== count($ids)) {
                throw ValidationException::withMessages(['ids' => 'One of these categories no longer exists.']);
            }

            if ($categories->pluck('parent_id')->unique()->count() > 1) {
                throw ValidationException::withMessages(['ids' => 'Only categories under the same parent can be reordered together.']);
            }

            foreach ($ids as $position => $id) {
                $category = $categories->get($id);
                if ($category !== null && $category->sort_order !== $position) {
                    $category->sort_order = $position;
                    $category->save();
                }
            }
        });
    }
}
