<?php

declare(strict_types=1);

namespace App\Http\Data\Admin\Blog;

use Spatie\LaravelData\Data;

/** An image placed in the post body. */
final class BlogInlineImageData extends Data
{
    public function __construct(
        public string $id,
        public string $uuid,
        public string $alt,
        public string $caption,
        public ?string $preview,
    ) {}
}
