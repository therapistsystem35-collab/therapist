<?php

declare(strict_types=1);

namespace App\Domains\Blog\Actions;

use App\Domains\Blog\Models\BlogCategory;
use App\Support\Database\IntCaseExpression;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

final class ReorderBlogCategoriesAction
{
    /**
     * Every category in its new order; the position becomes `sort_order`. One UPDATE for the whole list, and
     * nothing is saved when an id is unknown (404). Rows already at their position are not written.
     *
     * @param  list<int>  $ids
     */
    public function execute(array $ids): void
    {
        // A repeated id keeps its last position, as the old one-save-per-row loop did.
        $sortOrder = [];
        foreach (array_values($ids) as $index => $id) {
            $sortOrder[(int) $id] = $index;
        }

        if ($sortOrder === []) {
            return;
        }

        DB::transaction(function () use ($sortOrder): void {
            $keys = array_keys($sortOrder);
            $found = BlogCategory::query()->whereKey($keys)->pluck('id')->map(fn ($id): int => (int) $id)->all();
            $missing = array_values(array_diff($keys, $found));

            if ($missing !== []) {
                throw (new ModelNotFoundException)->setModel(BlogCategory::class, $missing);
            }

            $case = IntCaseExpression::sql('id', $sortOrder);

            BlogCategory::query()
                ->whereKey($keys)
                ->whereRaw("sort_order IS DISTINCT FROM ({$case})")
                ->update(['sort_order' => DB::raw($case)]);
        });
    }
}
