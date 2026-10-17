<?php

declare(strict_types=1);

namespace App\Domains\Blog\Services;

use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Repositories\Contracts\IBlogPostRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

final class PublicBlogService
{
    public function __construct(private readonly IBlogPostRepository $posts) {}

    /** @return array{posts:LengthAwarePaginator<BlogPost>,featured:?BlogPost,categories:Collection<int,BlogCategory>} */
    public function index(string $locale, ?string $query = null, ?BlogCategory $category = null): array
    {
        $builder = $this->posts->public($locale);
        if ($category !== null) {
            $builder->where('blog_category_id', $category->id);
        }
        if ($query !== null && $query !== '') {
            $escaped = addcslashes($query, '%_\\');
            $builder->where(fn ($search) => $search
                ->where('title', 'ilike', '%'.$escaped.'%')
                ->orWhere('excerpt', 'ilike', '%'.$escaped.'%')
                ->orWhere('summary', 'ilike', '%'.$escaped.'%'));
        }

        $featured = (clone $builder)->first();
        $posts = $builder->when($featured, fn ($items) => $items->whereKeyNot($featured->getKey()))
            ->paginate(12)->withQueryString();
        if ($posts->currentPage() > $posts->lastPage() && $posts->currentPage() > 1) {
            abort(404);
        }

        return [
            'posts' => $posts,
            'featured' => $featured,
            'categories' => BlogCategory::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get(),
        ];
    }

    public function category(string $slug): BlogCategory
    {
        return BlogCategory::query()->where('slug', $slug)->where('is_active', true)->firstOrFail();
    }

    public function article(string $locale, string $slug): BlogPost
    {
        return $this->posts->public($locale)->where('slug', $slug)->firstOrFail();
    }

    public function translation(BlogPost $post, string $locale): ?BlogPost
    {
        return $this->posts->public($locale)->where('translation_group_id', $post->translation_group_id)->first();
    }

    /** @return Collection<int,BlogPost> */
    public function related(BlogPost $post): Collection
    {
        if ($post->blog_category_id === null) {
            return new Collection;
        }

        return $this->posts->public($post->locale)
            ->where('blog_category_id', $post->blog_category_id)
            ->whereKeyNot($post->getKey())
            ->limit(3)
            ->get();
    }
}
