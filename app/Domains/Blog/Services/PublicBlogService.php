<?php

declare(strict_types=1);

namespace App\Domains\Blog\Services;

use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Models\BlogPostTranslation;
use App\Domains\Blog\Models\BlogSlugRedirect;
use App\Domains\Blog\Repositories\BlogPostRepository;
use App\Domains\Blog\Support\BlogLocale;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The public blog in one locale. Every public post is listed in every blog locale: in the reader's language when it
 * is written in it, else in the first language it has (BlogLocale::fallbackOrder()). A post shown in another
 * language keeps the reader's URL (/fr/blog/{english-slug}) and points its canonical at its own language's URL.
 */
final class PublicBlogService
{
    public function __construct(private readonly BlogPostRepository $posts) {}

    /** @return array{posts:LengthAwarePaginator<BlogPost>,featured:?BlogPost,categories:Collection<int,BlogCategory>} */
    public function index(string $locale, ?string $query = null, ?BlogCategory $category = null): array
    {
        $builder = $this->posts->public();
        if ($category !== null) {
            $builder->where('blog_category_id', $category->id);
        }
        if ($query !== null && $query !== '') {
            $escaped = addcslashes($query, '%_\\');
            $builder->whereHas('translations', fn (Builder $text) => $text->whereIn('locale', BlogLocale::enabled())->where(fn (Builder $search) => $search
                ->where('title', 'ilike', '%'.$escaped.'%')
                ->orWhere('excerpt', 'ilike', '%'.$escaped.'%')
                ->orWhere('tldr', 'ilike', '%'.$escaped.'%')));
        }

        $featured = (clone $builder)->first()?->localize($locale);
        $posts = $builder->when($featured, fn ($items) => $items->whereKeyNot($featured->getKey()))
            ->paginate(12)->withQueryString();
        if ($posts->currentPage() > $posts->lastPage() && $posts->currentPage() > 1) {
            abort(404);
        }
        $posts->getCollection()->each(fn (BlogPost $post) => $post->localize($locale));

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

    /**
     * /{locale}/blog/{slug}: the post to show (localized), or the URL to 301 to, or null for a 404.
     *
     * - The slug of the post's text in $locale: that post.
     * - The slug of another language of a post with no $locale text: the post in that language (the fallback), when
     *   it is the language the fallback picks; else a 301 to the fallback's slug.
     * - The slug of another language of a post written in $locale: a 301 to its $locale slug.
     * - An old slug: a 301 to where the post lives now.
     */
    public function article(string $locale, string $slug): BlogPost|string|null
    {
        $own = $this->posts->public()
            ->whereHas('translations', fn (Builder $text) => $text->where('locale', $locale)->where('slug', $slug))
            ->first();
        if ($own !== null) {
            return $own->localize($locale);
        }

        $other = $this->posts->public()
            ->whereHas('translations', fn (Builder $text) => $text->whereIn('locale', BlogLocale::enabled())->where('slug', $slug))
            ->get()
            ->sortBy(fn (BlogPost $post): int => (int) array_search(
                $post->translations->firstWhere('slug', $slug)?->locale,
                BlogLocale::fallbackOrder($locale),
                true,
            ))
            ->first();
        if ($other !== null) {
            $other->localize($locale);

            return $other->slug === $slug ? $other : $this->url($locale, $other->slug);
        }

        return $this->redirectFor($locale, $slug);
    }

    /** Where an old slug of a public post now lives, for a 301; null when the slug never belonged to one. */
    public function redirectFor(string $locale, string $slug): ?string
    {
        $redirect = BlogSlugRedirect::query()->where('locale', $locale)->where('old_slug', $slug)->first();
        if ($redirect === null) {
            return null;
        }

        $post = $this->posts->public()->whereKey($redirect->blog_post_id)->first();

        return $post !== null ? $this->url($locale, $post->localize($locale)->slug) : null;
    }

    /**
     * The post's own URL in every blog locale it is written in (its hreflang alternates), English as x-default.
     *
     * @return array<string, string>
     */
    public function alternates(BlogPost $post): array
    {
        $alternates = [];
        foreach (BlogLocale::enabled() as $locale) {
            $text = $post->translationIn($locale);
            if ($text instanceof BlogPostTranslation) {
                $alternates[$locale] = $this->url($locale, $text->slug);
            }
        }
        if (count($alternates) < 2) {
            return [];
        }
        $alternates['x-default'] = $alternates['en'] ?? reset($alternates);

        return $alternates;
    }

    /**
     * Three related posts, read in $locale: the hand-picked ones first (in the editor's order, public ones only), then
     * the newest of the same category, those written in $locale first.
     *
     * @return Collection<int,BlogPost>
     */
    public function related(BlogPost $post, string $locale, int $limit = 3): Collection
    {
        $picked = $post->relatedPosts()->pluck('related_post_id')->map(fn ($id): int => (int) $id)->all();
        $related = new Collection;

        if ($picked !== []) {
            $found = $this->posts->public()->whereKey($picked)->get()->keyBy('id');
            foreach ($picked as $id) {
                if ($found->has($id) && $related->count() < $limit) {
                    $related->push($found->get($id));
                }
            }
        }

        if ($related->count() < $limit && $post->blog_category_id !== null) {
            // Posts written in the reader's language first, newest first within each group.
            $related = $related->concat($this->posts->public()
                ->where('blog_category_id', $post->blog_category_id)
                ->whereKeyNot([$post->getKey(), ...$related->modelKeys()])
                ->reorder()
                ->orderByRaw('EXISTS (SELECT 1 FROM blog_post_translations t WHERE t.blog_post_id = blog_posts.id AND t.locale = ?) DESC', [$locale])
                ->orderByDesc('published_at')
                ->limit($limit - $related->count())
                ->get());
        }

        return $related->each(fn (BlogPost $item) => $item->localize($locale))->values();
    }

    private function url(string $locale, string $slug): string
    {
        return route('blog.show', ['locale' => $locale, 'slug' => $slug]);
    }
}
