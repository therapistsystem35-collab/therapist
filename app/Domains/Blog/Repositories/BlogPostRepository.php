<?php

declare(strict_types=1);

namespace App\Domains\Blog\Repositories;

use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Support\BlogLocale;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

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
     * The admin list, newest edit first, ten per page. Search reads every language's title; `locale` keeps the posts
     * written in that language.
     *
     * @return LengthAwarePaginator<int, BlogPost>
     */
    public function adminPage(?string $search, ?string $status, ?string $locale, ?int $categoryId, int $page): LengthAwarePaginator
    {
        return BlogPost::query()
            ->with(['featuredImage', 'category', 'translations'])
            ->orderByDesc('updated_at')
            ->when($search !== null && $search !== '', fn (Builder $query) => $query->whereHas(
                'translations',
                fn (Builder $text) => $text->where('title', 'ilike', '%'.addcslashes((string) $search, '%_\\').'%'),
            ))
            ->when($status === 'trashed', fn (Builder $query) => $query->onlyTrashed())
            ->when(filled($status) && $status !== 'trashed', fn (Builder $query) => $query->where('status', $status))
            ->when(filled($locale), fn (Builder $query) => $query->whereHas('translations', fn (Builder $text) => $text->where('locale', $locale)))
            ->when($categoryId !== null, fn (Builder $query) => $query->where('blog_category_id', $categoryId))
            ->paginate(perPage: 10, page: $page);
    }

    public function findForEditor(int $id): BlogPost
    {
        return BlogPost::query()->withTrashed()->with(['featuredImage', 'category', 'images', 'relatedPosts:id', 'translations'])->findOrFail($id);
    }

    /**
     * Posts the editor can pick as related (and link to): every other post, newest first.
     *
     * @return Collection<int, BlogPost>
     */
    public function relatable(?int $exceptId): Collection
    {
        return BlogPost::query()
            ->with('translations:id,blog_post_id,locale,title,slug')
            ->when($exceptId !== null, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->orderByDesc('published_at')->orderByDesc('id')
            ->limit(200)
            ->get(['id', 'status', 'published_at']);
    }

    /**
     * Public posts (published and due), newest first; the caller localizes them. Only the text in the blog's
     * languages (BlogLocale::enabled()) is loaded: a post written only in a switched-off language is not public, and
     * a switched-off language is never shown as another language's fallback.
     *
     * @return Builder<BlogPost>
     */
    public function public(): Builder
    {
        $locales = BlogLocale::enabled();

        return BlogPost::query()
            ->public()
            ->whereHas('translations', fn (Builder $text) => $text->whereIn('locale', $locales))
            ->with(['category', 'images', 'featuredImage', 'author', 'blogAuthor', 'translations' => fn ($text) => $text->whereIn('locale', $locales)])
            ->orderByDesc('published_at');
    }
}
