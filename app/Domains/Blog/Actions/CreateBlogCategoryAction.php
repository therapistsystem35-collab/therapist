<?php

declare(strict_types=1);

namespace App\Domains\Blog\Actions;

use App\Domains\Blog\Models\BlogCategory;

final class CreateBlogCategoryAction
{
    /** @param array<string,mixed> $data */
    public function execute(array $data): BlogCategory
    {
        return BlogCategory::query()->create($data);
    }
}
