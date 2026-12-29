<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Blog;

use Spatie\LaravelData\Data;

/** A post that can be linked as related; `url` only for a published one (it has a public address). */
final class BlogRelatedOptionData extends Data
{
    public function __construct(
        public string $id,
        public string $name,
        public ?string $url,
    ) {}
}
