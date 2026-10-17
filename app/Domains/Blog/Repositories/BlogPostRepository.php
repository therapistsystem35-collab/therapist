<?php

declare(strict_types=1);

namespace App\Domains\Blog\Repositories;

use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Repositories\Contracts\IBlogPostRepository;
use Illuminate\Database\Eloquent\Builder;

final class BlogPostRepository implements IBlogPostRepository
{
    public function create(array $attributes): BlogPost
    {
        return BlogPost::query()->create($attributes);
    }

    public function update(BlogPost $post, array $attributes): BlogPost
    {
        $post->fill($attributes)->save();

        return $post->refresh();
    }

    public function delete(BlogPost $post): void
    {
        $post->deleteOrFail();
    }

    public function public(string $locale): Builder
    {
        return BlogPost::query()
            ->public()
            ->where('locale', $locale)
            ->with(['category', 'images', 'featuredImage', 'author'])
            ->orderByDesc('published_at');
    }
}
