<?php

declare(strict_types=1);

namespace App\Domains\Blog\Actions;

use App\Domains\Blog\Models\BlogCategory;

final class ReorderBlogCategoriesAction
{
    /** @param list<int> $ids Every category in its new order; the position becomes `sort_order`. */
    public function execute(array $ids): void
    {
        foreach (array_values($ids) as $index => $id) {
            BlogCategory::query()->findOrFail($id)->forceFill(['sort_order' => $index])->save();
        }
    }
}
