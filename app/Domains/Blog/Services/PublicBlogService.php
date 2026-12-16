<?php

declare(strict_types=1);

namespace App\Domains\Blog\Services;

use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Models\BlogSlugRedirect;
use App\Domains\Blog\Repositories\BlogPostRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

final class PublicBlogService
{
    public function __construct(private readonly BlogPostRepository $posts) {}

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
                ->orWhere('tldr', 'ilike', '%'.$escaped.'%'));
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

    public function article(string $locale, string $slug): ?BlogPost
    {
        return $this->posts->public($locale)->where('slug', $slug)->first();
    }

    /** Where an old slug of a public post now lives, for a 301; null when the slug never belonged to one. */
    public function redirectFor(string $locale, string $slug): ?string
    {
        $redirect = BlogSlugRedirect::query()->where('locale', $locale)->where('old_slug', $slug)->first();
        if ($redirect === null) {
            return null;
        }

        $post = BlogPost::query()->public()->whereKey($redirect->blog_post_id)->first(['id', 'locale', 'slug']);

        return $post !== null ? route('blog.show', ['locale' => $post->locale, 'slug' => $post->slug]) : null;
    }

    public function translation(BlogPost $post, string $locale): ?BlogPost
    {
        return $this->posts->public($locale)->where('translation_group_id', $post->translation_group_id)->first();
    }

    /**
     * Three related posts: the hand-picked ones first (in the editor's order, public ones only), then the newest
     * of the same category.
     *
     * @return Collection<int,BlogPost>
     */
    public function related(BlogPost $post, int $limit = 3): Collection
    {
        $picked = $post->relatedPosts()->pluck('related_post_id')->map(fn ($id): int => (int) $id)->all();
        $related = new Collection;

        if ($picked !== []) {
            $found = $this->posts->public($post->locale)->whereKey($picked)->get()->keyBy('id');
            foreach ($picked as $id) {
                if ($found->has($id) && $related->count() < $limit) {
                    $related->push($found->get($id));
                }
            }
        }

        if ($related->count() < $limit && $post->blog_category_id !== null) {
            $related = $related->concat($this->posts->public($post->locale)
                ->where('blog_category_id', $post->blog_category_id)
                ->whereKeyNot([$post->getKey(), ...$related->modelKeys()])
                ->limit($limit - $related->count())
                ->get());
        }

        return $related->values();
    }
}
