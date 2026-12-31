<?php

declare(strict_types=1);

namespace App\Http\Seo;

use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Support\BlogLocale;
use App\Support\Localization\PublicLocale;
use DOMDocument;

/**
 * Builds /sitemap.xml from the public routes: marketing pages in every locale, the blog index, and
 * published, indexable posts (one entry per language they are written in) and categories, in the blog's
 * locales (BlogLocale::enabled()).
 */
final class SitemapBuilder
{
    private const string INDEXABLE = 'index,follow';

    public function build(): string
    {
        $blogLocales = BlogLocale::enabled();
        $entries = [...$this->marketingEntries(), ...$this->blogIndexEntries($blogLocales), ...$this->postEntries($blogLocales), ...$this->categoryEntries($blogLocales)];

        $document = new DOMDocument('1.0', 'UTF-8');
        $document->formatOutput = true;
        $urlset = $document->createElementNS('http://www.sitemaps.org/schemas/sitemap/0.9', 'urlset');
        $urlset->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:xhtml', 'http://www.w3.org/1999/xhtml');
        $document->appendChild($urlset);
        foreach ($entries as $entry) {
            $url = $urlset->appendChild($document->createElement('url'));
            foreach (['loc', 'lastmod', 'changefreq', 'priority'] as $field) {
                if (isset($entry[$field])) {
                    $url->appendChild($document->createElement($field, htmlspecialchars((string) $entry[$field], ENT_XML1)));
                }
            }
            foreach ($entry['alternates'] as $language => $href) {
                $link = $document->createElementNS('http://www.w3.org/1999/xhtml', 'xhtml:link');
                $link->setAttribute('rel', 'alternate');
                $link->setAttribute('hreflang', $language);
                $link->setAttribute('href', $href);
                $url->appendChild($link);
            }
        }

        return (string) $document->saveXML();
    }

    /** @return list<array<string, mixed>> */
    private function marketingEntries(): array
    {
        $entries = [];
        foreach ([['public.home', 'weekly', '1.0'], ['about', 'monthly', '0.8'], ['contact.show', 'monthly', '0.7'], ['policies', 'yearly', '0.4']] as [$name, $frequency, $priority]) {
            $alternates = $this->alternates(fn (string $locale): string => $this->route($name, $locale), PublicLocale::supported());
            foreach (PublicLocale::supported() as $locale) {
                $entries[] = ['loc' => $this->route($name, $locale), 'changefreq' => $frequency, 'priority' => $priority, 'alternates' => $alternates];
            }
        }

        return $entries;
    }

    /**
     * @param  list<string>  $locales
     * @return list<array<string, mixed>>
     */
    private function blogIndexEntries(array $locales): array
    {
        $alternates = count($locales) > 1 ? $this->alternates(fn (string $locale): string => $this->route('blog.index', $locale), $locales) : [];

        return array_map(fn (string $locale): array => [
            'loc' => $this->route('blog.index', $locale), 'changefreq' => 'weekly', 'priority' => '0.8', 'alternates' => $alternates,
        ], $locales);
    }

    /**
     * One entry per language a post is written in (a page showing another language's text is not listed: its
     * canonical is that language's page), with its other languages as alternates.
     *
     * @param  list<string>  $locales
     * @return list<array<string, mixed>>
     */
    private function postEntries(array $locales): array
    {
        $posts = BlogPost::query()->public()->where('robots', self::INDEXABLE)
            ->with(['translations' => fn ($query) => $query->whereIn('locale', $locales)->select('id', 'blog_post_id', 'locale', 'slug')])
            ->orderByDesc('published_at')->orderBy('id')->get();
        $entries = [];
        foreach ($posts as $post) {
            $texts = $post->translations->sortBy(fn ($text): int => (int) array_search($text->locale, $locales, true))->values();
            $alternates = $texts->count() > 1
                ? $this->alternates(fn (string $locale): string => $this->route('blog.show', $locale, ['slug' => (string) $texts->firstWhere('locale', $locale)?->slug]), $texts->pluck('locale')->all())
                : [];
            if ($alternates !== [] && ! isset($alternates['en'])) {
                $alternates['x-default'] = reset($alternates);
            }
            foreach ($texts as $text) {
                $entries[] = [
                    'loc' => $this->route('blog.show', $text->locale, ['slug' => $text->slug]),
                    'lastmod' => ($post->content_updated_at ?: $post->published_at)->toAtomString(),
                    'alternates' => $alternates,
                ];
            }
        }

        return $entries;
    }

    /**
     * A category page in each blog locale it has a post written in.
     *
     * @param  list<string>  $blogLocales
     * @return list<array<string, mixed>>
     */
    private function categoryEntries(array $blogLocales): array
    {
        $postScope = fn ($query) => $query->public()->where('robots', self::INDEXABLE);
        $categories = BlogCategory::query()->where('is_active', true)
            ->whereHas('posts', $postScope)
            ->with(['posts' => fn ($query) => $postScope($query)->select('id', 'blog_category_id', 'published_at', 'content_updated_at')->with('translations:id,blog_post_id,locale')])
            ->get();
        $entries = [];
        foreach ($categories as $category) {
            $written = $category->posts->flatMap(fn (BlogPost $post) => $post->translations->pluck('locale'))->unique()->all();
            $locales = array_values(array_filter($blogLocales, fn (string $locale): bool => in_array($locale, $written, true)));
            $alternates = count($locales) > 1 ? $this->alternates(fn (string $locale): string => $this->route('blog.category', $locale, ['slug' => $category->slug]), $locales) : [];
            foreach ($locales as $locale) {
                $latest = $category->posts->filter(fn (BlogPost $post): bool => $post->translationIn($locale) !== null)
                    ->max(fn (BlogPost $post) => ($post->content_updated_at ?: $post->published_at)->getTimestamp());
                $entries[] = [
                    'loc' => $this->route('blog.category', $locale, ['slug' => $category->slug]),
                    'lastmod' => date(DATE_ATOM, (int) $latest),
                    'alternates' => $alternates,
                ];
            }
        }

        return $entries;
    }

    /**
     * @param  callable(string): string  $url
     * @param  list<string>  $locales
     * @return array<string, string>
     */
    private function alternates(callable $url, array $locales): array
    {
        $alternates = [];
        foreach ($locales as $locale) {
            $alternates[$locale] = $url($locale);
        }
        if (isset($alternates['en'])) {
            $alternates['x-default'] = $alternates['en'];
        }

        return $alternates;
    }

    /** @param array<string, string> $parameters */
    private function route(string $name, string $locale, array $parameters = []): string
    {
        return rtrim((string) config('app.url'), '/').route($name, ['locale' => $locale, ...$parameters], absolute: false);
    }
}
