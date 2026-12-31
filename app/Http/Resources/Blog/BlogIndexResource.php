<?php

declare(strict_types=1);

namespace App\Http\Resources\Blog;

use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Support\BlogLocale;
use App\Http\Resources\Site\SiteChromeResource;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

/**
 * Props of the `blog.index` page: /{locale}/blog and /{locale}/blog/category/{slug}, with the
 * same head, JSON-LD (CollectionPage) and content rules for the blog index page.
 */
final class BlogIndexResource
{
    /**
     * @param  array{posts: LengthAwarePaginator<BlogPost>, featured: ?BlogPost, categories: Collection<int, BlogCategory>}  $index  PublicBlogService::index()
     * @return array<string, mixed>
     */
    public static function make(string $locale, array $index, string $query, ?BlogCategory $category): array
    {
        $canonical = $category !== null
            ? route('blog.category', ['locale' => $locale, 'slug' => $category->slug])
            : route('blog.index', ['locale' => $locale]);
        $title = $category !== null ? $category->name($locale).' | '.__('blog.seo_title') : (string) __('blog.seo_title');
        $description = (string) ($category?->description($locale) ?? __('blog.seo_description'));
        // A category's own meta title and description are written in English, so only the English page uses them.
        $headTitle = $locale === 'en' && filled($category?->meta_title) ? (string) $category->meta_title : $title;
        $headDescription = $locale === 'en' && filled($category?->meta_description) ? (string) $category->meta_description : $description;
        $blogUrl = static fn (string $code): string => $category !== null
            ? route('blog.category', ['locale' => $code, 'slug' => $category->slug])
            : route('blog.index', ['locale' => $code]);
        $locales = BlogLocale::switchUrls($locale, $blogUrl($locale), $blogUrl);
        $blogLocales = BlogLocale::enabled();

        /** @var LengthAwarePaginator<BlogPost> $posts */
        $posts = $index['posts'];
        $featured = $index['featured'];
        $listed = collect([$featured])->filter()->concat($posts->getCollection());

        return [
            'chrome' => SiteChromeResource::for($locale, 'blog', $locales),
            'head' => BlogHead::make(
                locale: $locale,
                title: $headTitle,
                description: $headDescription,
                canonical: $canonical,
                robots: $query !== '' ? 'noindex,follow' : 'index,follow',
                alternates: count($blogLocales) > 1
                    ? [...array_intersect_key($locales, array_flip($blogLocales)), 'x-default' => $locales['en']]
                    : [],
            ),
            'jsonLd' => [[
                '@type' => 'CollectionPage',
                'name' => $headTitle,
                'description' => $headDescription,
                'url' => $canonical,
                'inLanguage' => $locale,
                'mainEntity' => [
                    '@type' => 'ItemList',
                    'numberOfItems' => $listed->count(),
                    'itemListElement' => $listed->values()->map(fn (BlogPost $post, int $position): array => [
                        '@type' => 'ListItem',
                        'position' => $position + 1,
                        'url' => route('blog.show', ['locale' => $locale, 'slug' => $post->slug]),
                        'name' => $post->title,
                    ])->all(),
                ],
            ]],
            'heading' => $category?->name($locale),
            'description' => $description,
            'search' => ['action' => $canonical, 'query' => $query],
            'categories' => [
                'all' => ['url' => route('blog.index', ['locale' => $locale]), 'current' => $category === null],
                'items' => $index['categories']->map(fn (BlogCategory $item): array => [
                    'slug' => $item->slug,
                    'name' => $item->name($locale),
                    'url' => route('blog.category', ['locale' => $locale, 'slug' => $item->slug]),
                    'current' => $category?->is($item) ?? false,
                ])->values()->all(),
            ],
            'featured' => $featured !== null ? BlogCardResource::make($featured, $locale) : null,
            'posts' => $posts->getCollection()->map(fn (BlogPost $post): array => BlogCardResource::make($post, $locale))->values()->all(),
            'pagination' => [
                'current' => $posts->currentPage(),
                'last' => $posts->lastPage(),
                'urls' => $posts->lastPage() > 1 ? $posts->getUrlRange(1, $posts->lastPage()) : [],
            ],
            'links' => [
                'contact' => route('contact.show', ['locale' => $locale]),
                'features' => route('public.home', ['locale' => $locale]).'#features',
            ],
        ];
    }
}
