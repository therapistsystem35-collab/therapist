<?php

declare(strict_types=1);

namespace App\Domains\Blog\Repositories;

use App\Domains\Blog\Models\BlogAuthor;
use Illuminate\Database\Eloquent\Collection;

final class BlogAuthorRepository
{
    public function findWithPostCount(int $id): BlogAuthor
    {
        return BlogAuthor::query()->withCount('posts')->findOrFail($id);
    }

    /**
     * The admin list by name, matching the name, slug, job title or credentials.
     *
     * @return Collection<int, BlogAuthor>
     */
    public function search(string $search): Collection
    {
        $query = BlogAuthor::query()->withCount('posts')->orderBy('name');

        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function ($builder) use ($like): void {
                $builder->where('name', 'ilike', $like)
                    ->orWhere('slug', 'ilike', $like)
                    ->orWhere('job_title', 'ilike', $like)
                    ->orWhere('credentials', 'ilike', $like);
            });
        }

        return $query->get();
    }

    /**
     * Active authors for the post editor's picker, plus the post's own one when it was turned off.
     *
     * @return Collection<int, BlogAuthor>
     */
    public function pickable(?int $includeId = null): Collection
    {
        return BlogAuthor::query()
            ->where(fn ($query) => $query->where('is_active', true)
                ->when($includeId, fn ($builder, int $id) => $builder->orWhere('id', $id)))
            ->orderBy('name')->get();
    }

    public function slugTaken(string $slug, ?int $ignoreId = null): bool
    {
        return BlogAuthor::query()->where('slug', $slug)
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists();
    }
}
