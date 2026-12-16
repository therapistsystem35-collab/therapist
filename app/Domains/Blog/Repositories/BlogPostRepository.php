<?php

declare(strict_types=1);

namespace App\Domains\Blog\Repositories;

use App\Domains\Blog\Models\BlogPost;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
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

    /**
     * The admin list, newest edit first, ten per page.
     *
     * @return LengthAwarePaginator<int, BlogPost>
     */
    public function adminPage(?string $search, ?string $status, ?string $locale, ?int $categoryId, int $page): LengthAwarePaginator
    {
        return BlogPost::query()
            ->with(['featuredImage', 'category'])
            ->orderByDesc('updated_at')
            ->when($search !== null && $search !== '', fn (Builder $query) => $query->where('title', 'ilike', '%'.addcslashes((string) $search, '%_\\').'%'))
            ->when($status === 'trashed', fn (Builder $query) => $query->onlyTrashed())
            ->when(filled($status) && $status !== 'trashed', fn (Builder $query) => $query->where('status', $status))
            ->when(filled($locale), fn (Builder $query) => $query->where('locale', $locale))
            ->when($categoryId !== null, fn (Builder $query) => $query->where('blog_category_id', $categoryId))
            ->paginate(perPage: 10, page: $page);
    }

    public function findForEditor(int $id): BlogPost
    {
        return BlogPost::query()->withTrashed()->with(['featuredImage', 'category', 'images', 'relatedPosts:id'])->findOrFail($id);
    }

    /**
     * Posts the editor can pick as related: every other post in the language, newest first.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, BlogPost>
     */
    public function relatable(string $locale, ?int $exceptId): \Illuminate\Database\Eloquent\Collection
    {
        return BlogPost::query()
            ->where('locale', $locale)
            ->when($exceptId !== null, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->orderByDesc('published_at')->orderByDesc('id')
            ->limit(200)
            ->get(['id', 'title', 'slug', 'status', 'locale', 'published_at']);
    }

    /** @return Builder<BlogPost> */
    public function public(string $locale): Builder
    {
        return BlogPost::query()
            ->public()
            ->where('locale', $locale)
            ->with(['category', 'images', 'featuredImage', 'author', 'blogAuthor'])
            ->orderByDesc('published_at');
    }
}
