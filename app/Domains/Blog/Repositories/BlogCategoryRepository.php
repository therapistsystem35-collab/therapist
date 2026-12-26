<?php

declare(strict_types=1);

namespace App\Domains\Blog\Repositories;

use App\Domains\Blog\Models\BlogCategory;
use Illuminate\Database\Eloquent\Collection;

final class BlogCategoryRepository
{
    public function findWithPostCount(int $id): BlogCategory
    {
        return BlogCategory::query()->withCount('posts')->findOrFail($id);
    }

    /**
     * The admin list in display order, matching the English or Arabic name or the slug.
     *
     * @return Collection<int, BlogCategory>
     */
    public function search(string $search): Collection
    {
        $query = BlogCategory::query()->withCount('posts')->orderBy('sort_order')->orderBy('name_en');

        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function ($builder) use ($like): void {
                $builder->where('name_en', 'ilike', $like)
                    ->orWhere('name_ar', 'ilike', $like)
                    ->orWhere('slug', 'ilike', $like);
            });
        }

        return $query->get();
    }

    /**
     * Active categories for the post pickers, plus the post's own one when it was turned off.
     *
     * @return Collection<int, BlogCategory>
     */
    public function pickable(?int $includeId = null): Collection
    {
        return BlogCategory::query()
            ->where(fn ($query) => $query->where('is_active', true)
                ->when($includeId, fn ($builder, int $id) => $builder->orWhere('id', $id)))
            ->orderBy('sort_order')->orderBy('name_en')->get();
    }

    public function slugTaken(string $slug): bool
    {
        return BlogCategory::query()->where('slug', $slug)->exists();
    }
}
