<?php

declare(strict_types=1);

namespace App\Domains\Blog\Repositories;

use App\Domains\Blog\Models\BlogPost;
use Illuminate\Database\Eloquent\Builder;

final class BlogPostRepository
{
    /** @param array<string,mixed> $attributes */
    public function create(array $attributes): BlogPost
    {
        return BlogPost::query()->create($attributes);
    }

    /** @param array<string,mixed> $attributes */
    public function update(BlogPost $post, array $attributes): BlogPost
    {
        $post->fill($attributes)->save();

        return $post->refresh();
    }

    public function delete(BlogPost $post): void
    {
        $post->deleteOrFail();
    }

    /** @return Builder<BlogPost> */
    public function public(string $locale): Builder
    {
        return BlogPost::query()
            ->public()
            ->where('locale', $locale)
            ->with(['category', 'images', 'featuredImage', 'author'])
            ->orderByDesc('published_at');
    }
}
