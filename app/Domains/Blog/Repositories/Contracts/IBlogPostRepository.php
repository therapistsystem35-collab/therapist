<?php

declare(strict_types=1);

namespace App\Domains\Blog\Repositories\Contracts;

use App\Domains\Blog\Models\BlogPost;
use Illuminate\Database\Eloquent\Builder;

interface IBlogPostRepository
{
    /** @param array<string,mixed> $attributes */
    public function create(array $attributes): BlogPost;

    /** @param array<string,mixed> $attributes */
    public function update(BlogPost $post, array $attributes): BlogPost;

    public function delete(BlogPost $post): void;

    /** @return Builder<BlogPost> */
    public function public(string $locale): Builder;
}
