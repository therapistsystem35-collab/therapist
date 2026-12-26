<?php

declare(strict_types=1);

namespace App\Domains\Blog\Presenters;

use App\Domains\Blog\Models\BlogCategory;

final class BlogCategoryPresenter
{
    public static function postsCount(BlogCategory $category): int
    {
        return (int) ($category->posts_count ?? $category->posts()->count());
    }

    /** The body of the delete confirmation. */
    public static function deleteMessage(BlogCategory $category): string
    {
        $count = self::postsCount($category);
        if ($count > 0) {
            return sprintf('This category is used by %d %s, so it cannot be deleted.', $count, $count === 1 ? 'post' : 'posts');
        }

        return 'This cannot be undone.';
    }
}
