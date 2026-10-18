<?php

declare(strict_types=1);

namespace App\Domains\Blog\Actions;

use App\Domains\Blog\Models\BlogCategory;
use Illuminate\Validation\ValidationException;

final class DeleteBlogCategoryAction
{
    public function execute(BlogCategory $category): void
    {
        $count = $category->posts()->count();
        if ($count > 0) {
            throw ValidationException::withMessages(['category' => sprintf(
                'This category is used by %d %s and cannot be deleted. Move or delete those posts first.',
                $count,
                $count === 1 ? 'post' : 'posts',
            )]);
        }
        $category->deleteOrFail();
    }
}
