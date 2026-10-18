<?php

declare(strict_types=1);

namespace App\Domains\Blog\Actions;

use App\Domains\Blog\Models\BlogCategory;

final class UpdateBlogCategoryAction
{
    /** @param array<string,mixed> $data */
    public function execute(BlogCategory $category, array $data): BlogCategory
    {
        $category->fill($data)->save();

        return $category->refresh();
    }
}
