<?php

declare(strict_types=1);

namespace App\Http\Resources\Blog;

use App\Domains\Blog\Models\BlogPost;
use App\Http\Resources\Site\SiteChromeResource;
use App\Support\Localization\PublicLocale;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

/**
 * Props of the `blog.article` page: /{locale}/blog/{slug} and the admin preview, with the same head,
 * JSON-LD (BlogPosting, BreadcrumbList, FAQPage) and content for the blog article page. The text may be in another
 * language than the page (`contentLocale`, `contentDir`) when the post is not written in the reader's language.
 * `bodyHtml` is BlogContentRenderer::renderWithToc() output (markdown with raw HTML stripped).
 */
final class BlogArticleResource
{
    /**
     * @param  string  $pageLocale  the reader's locale (the chrome, dates and labels); the text is in $post->locale,
     *                              which differs when the post is not written in the reader's language (the fallback)
     * @param  array{html: HtmlString|string, toc: list<array{id: string, title: string}>}  $rendered
     * @param  Collection<int, BlogPost>  $related  localized in $pageLocale
     * @param  array<string, string>  $alternates  the post's own URL per blog locale (PublicBlogService::alternates)
     * @param  array<string, string>  $locales  The page in every supported locale (BlogLocale::switchUrls)
     * @return array<string, mixed>
     */
    public static function make(
        BlogPost $post,
        string $pageLocale,
        array $rendered,
        Collection $related,
        array $alternates,
        array $locales,
        bool $preview = false,
    ): array {
        $locale = $pageLocale;
        $contentLocale = $post->locale;
        $ownUrl = route('blog.show', ['locale' => $contentLocale, 'slug' => $post->slug]);
        // A post republished elsewhere (or a near-duplicate) can point its canonical at the original; a post shown in
        // another language than the page's points at its own language's URL.
        $canonical = filled($post->canonical_url) ? (string) $post->canonical_url : $ownUrl;
        $author = $post->blogAuthor;
        $image = $post->featuredImage;
        $imageData = BlogImageResource::make($image);
        $publishedAt = $post->published_at ?? $post->created_at;
        $category = $post->category;
        $categoryName = $category?->name($locale);
        $categoryUrl = $category !== null ? route('blog.category', ['locale' => $locale, 'slug' => $category->slug]) : null;

        $breadcrumbs = [
            ['name' => (string) __('blog.home'), 'url' => route('public.home', ['locale' => $locale])],
            ['name' => (string) __('blog.blog'), 'url' => route('blog.index', ['locale' => $locale])],
        ];
        if ($category !== null) {
            $breadcrumbs[] = ['name' => (string) $categoryName, 'url' => (string) $categoryUrl];
        }

        // Saved through BlogPostData::faqs(): a list of filled {question, answer}.
        $faqs = $post->faqs ?? [];

        return [
            'chrome' => SiteChromeResource::for($locale, 'blog', $locales),
            'head' => BlogHead::make(
                locale: $locale,
                contentLocale: $contentLocale,
                title: (string) ($post->meta_title ?: $post->title),
                description: (string) ($post->meta_description ?: $post->excerpt),
                canonical: $canonical,
                robots: $preview ? 'noindex,nofollow' : (string) $post->robots,
                // A fallback page is not a translation: only the post's own pages list each other.
                alternates: $contentLocale === $locale ? $alternates : [],
                type: 'article',
                image: $imageData !== null ? ['url' => $imageData['hero'], 'width' => $imageData['width'], 'height' => $imageData['height']] : null,
            ),
            'jsonLd' => self::jsonLd($post, $canonical, $imageData, $breadcrumbs, $faqs),
            'preview' => $preview,
            'contentLocale' => $contentLocale,
            'contentDir' => PublicLocale::direction($contentLocale),
            'breadcrumbs' => $breadcrumbs,
            'category' => $category !== null ? ['slug' => $category->slug, 'name' => (string) $categoryName, 'url' => (string) $categoryUrl] : null,
            'title' => (string) $post->title,
            'excerpt' => (string) $post->excerpt,
            'byline' => [
                'author' => $post->bylineName(),
                'reviewer' => self::reviewer($post),
                'reviewedOn' => filled($post->reviewer_name) && $post->reviewed_at !== null ? BlogCardResource::date($post->reviewed_at, $locale) : null,
                'published' => BlogCardResource::date($publishedAt, $locale),
                'updated' => $post->content_updated_at !== null ? BlogCardResource::date($post->content_updated_at, $locale) : null,
                'minutes' => $post->readingTime(),
                'draft' => $preview && $post->published_at === null,
            ],
            'author' => $author !== null ? [
                'name' => $author->displayName(),
                'jobTitle' => $author->job_title,
                'bio' => $author->bio($locale),
                'photo' => $author->photoUrl(),
                'linkedin' => $author->linkedin_url,
            ] : null,
            'cover' => $imageData,
            'coverCaption' => filled($image?->caption) ? (string) $image->caption : null,
            'tldr' => filled($post->tldr) ? (string) $post->tldr : null,
            'toc' => $rendered['toc'],
            'bodyHtml' => (string) $rendered['html'],
            'faqs' => $faqs,
            'contactUrl' => route('contact.show', ['locale' => $locale]),
            'related' => $related->map(fn (BlogPost $item): array => BlogCardResource::make($item, $locale))->values()->all(),
        ];
    }

    /** "Maya Haddad, PT": the reviewer with credentials, or null when the post was not reviewed. */
    private static function reviewer(BlogPost $post): ?string
    {
        if (blank($post->reviewer_name)) {
            return null;
        }

        return filled($post->reviewer_credentials)
            ? trim((string) $post->reviewer_name).', '.trim((string) $post->reviewer_credentials)
            : trim((string) $post->reviewer_name);
    }

    /**
     * The BlogPosting author: the public author as a full Person (job title, credentials, photo, LinkedIn),
     * else the admin user's name.
     *
     * @return array<string, mixed>
     */
    private static function authorNode(BlogPost $post): array
    {
        $author = $post->blogAuthor;
        if ($author === null) {
            return ['@type' => 'Person', 'name' => (string) $post->author?->getDisplayName()];
        }

        return array_filter([
            '@type' => 'Person',
            'name' => (string) $author->name,
            'jobTitle' => $author->job_title,
            'honorificSuffix' => $author->credentials,
            'description' => $author->bio($post->locale),
            'image' => $author->photoUrl(),
            'sameAs' => filled($author->linkedin_url) ? [(string) $author->linkedin_url] : null,
        ], static fn (mixed $value): bool => $value !== null && $value !== '');
    }

    /**
     * BlogPosting, BreadcrumbList and, when the post has FAQs, FAQPage.
     *
     * @param  array<string, mixed>|null  $image
     * @param  list<array{name: string, url: string}>  $breadcrumbs
     * @param  list<array{question: string, answer: string}>  $faqs
     * @return list<array<string, mixed>>
     */
    private static function jsonLd(BlogPost $post, string $canonical, ?array $image, array $breadcrumbs, array $faqs): array
    {
        $baseUrl = rtrim((string) config('app.url'), '/');

        $nodes = [
            [
                '@type' => 'BlogPosting',
                'headline' => $post->title,
                'description' => $post->meta_description ?: $post->excerpt,
                'image' => $image !== null ? ['@type' => 'ImageObject', 'url' => $image['hero'], 'width' => $image['width'], 'height' => $image['height']] : null,
                'datePublished' => $post->published_at?->toAtomString(),
                'dateModified' => ($post->content_updated_at ?: $post->published_at)?->toAtomString(),
                'author' => self::authorNode($post),
                'publisher' => [
                    '@type' => 'Organization',
                    '@id' => $baseUrl.'/#organization',
                    'name' => (string) __('site.seo.organization_name'),
                    'url' => $baseUrl,
                    'description' => 'TheraLink is a physiotherapy practice management platform built in Lebanon.',
                    'sameAs' => ['https://www.instagram.com/theralink.lb', config('services.theralink.facebook_url', 'https://www.facebook.com/theralink.lb')],
                ],
                'inLanguage' => $post->locale,
                'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $canonical],
                'articleSection' => $post->category?->name($post->locale),
            ],
            [
                '@type' => 'BreadcrumbList',
                'itemListElement' => array_map(
                    static fn (array $crumb, int $index): array => ['@type' => 'ListItem', 'position' => $index + 1, 'name' => $crumb['name'], 'item' => $crumb['url']],
                    $breadcrumbs,
                    array_keys($breadcrumbs),
                ),
            ],
        ];

        if (filled($post->reviewer_name)) {
            // BlogPosting has no reviewer property; the WebPage it is the main entity of does.
            $nodes[0]['mainEntityOfPage'] += array_filter([
                'reviewedBy' => ['@type' => 'Person', 'name' => trim((string) $post->reviewer_name)],
                'lastReviewed' => $post->reviewed_at?->format('Y-m-d'),
            ]);
        }

        if ($faqs !== []) {
            $nodes[] = [
                '@type' => 'FAQPage',
                'mainEntity' => array_map(static fn (array $faq): array => [
                    '@type' => 'Question',
                    'name' => $faq['question'],
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => $faq['answer']],
                ], $faqs),
            ];
        }

        return $nodes;
    }
}
