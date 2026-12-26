<?php

declare(strict_types=1);

namespace App\Domains\Blog\Actions;

use App\Domains\Blog\Models\BlogCategory;

final class UpdateBlogCategoryAction
{
    /**
     * Fields left out keep their value; the slug never changes. A blank Arabic name falls back to the English one.
     *
     * @param  array<string,mixed>  $data
     */
    public function execute(BlogCategory $category, array $data): BlogCategory
    {
        unset($data['slug']);
        if (array_key_exists('name_en', $data) && ! filled($data['name_ar'] ?? null)) {
            $data['name_ar'] = (string) $data['name_en'];
        }

        $category->fill($data)->save();

        return $category->refresh();
    }
}
