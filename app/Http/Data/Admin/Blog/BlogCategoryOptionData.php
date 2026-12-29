<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Blog;

use Spatie\LaravelData\Data;

/** A category the post can be filed under. */
final class BlogCategoryOptionData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public string $slug,
    ) {}
}
