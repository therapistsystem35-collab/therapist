<?php

declare(strict_types=1);

namespace App\Domains\Blog\Actions;

use App\Domains\Blog\Models\BlogCategory;
use Illuminate\Validation\ValidationException;

final class DeleteBlogCategoryAction
{
    public function execute(BlogCategory $category): void
    {
        if ($category->posts()->exists()) {
            throw ValidationException::withMessages(['category' => 'This category has posts and cannot be deleted.']);
        }
        $category->deleteOrFail();
    }
}
