<?php

declare(strict_types=1);

namespace App\Http\Seo;

use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use DOMDocument;

/**
 * Builds /sitemap.xml from the public routes: marketing pages in both locales, the blog index, and
 * published, indexable posts and categories. Arabic blog URLs follow config('blog.arabic_enabled').
 */
final class SitemapBuilder
{
    private const string INDEXABLE = 'index,follow';

    public function build(): string
    {
        $arabic = (bool) config('blog.arabic_enabled');
        $entries = [...$this->marketingEntries(), ...$this->blogIndexEntries($arabic), ...$this->postEntries($arabic), ...$this->categoryEntries($arabic)];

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
            $alternates = $this->alternates(fn (string $locale): string => $this->route($name, $locale), ['en', 'ar']);
            foreach (['en', 'ar'] as $locale) {
                $entries[] = ['loc' => $this->route($name, $locale), 'changefreq' => $frequency, 'priority' => $priority, 'alternates' => $alternates];
            }
        }

        return $entries;
    }

    /** @return list<array<string, mixed>> */
    private function blogIndexEntries(bool $arabic): array
    {
        $locales = $arabic ? ['en', 'ar'] : ['en'];
        $alternates = $arabic ? $this->alternates(fn (string $locale): string => $this->route('blog.index', $locale), $locales) : [];

        return array_map(fn (string $locale): array => [
            'loc' => $this->route('blog.index', $locale), 'changefreq' => 'weekly', 'priority' => '0.8', 'alternates' => $alternates,
        ], $locales);
    }

    /** @return list<array<string, mixed>> */
    private function postEntries(bool $arabic): array
    {
        $posts = BlogPost::query()->published()->where('robots', self::INDEXABLE)
            ->when(! $arabic, fn ($query) => $query->where('locale', 'en'))
            ->orderBy('translation_group_id')->orderBy('locale')->get();
        $byGroup = $posts->groupBy('translation_group_id');
        $entries = [];
        foreach ($posts as $post) {
            $alternates = [];
            if ($arabic) {
                $alternates = $byGroup->get($post->translation_group_id, collect())->mapWithKeys(fn ($translation) => [
                    $translation->locale => $this->route('blog.show', $translation->locale, ['slug' => $translation->slug]),
                ])->all();
                if (isset($alternates['en'])) {
                    $alternates['x-default'] = $alternates['en'];
                }
            }
            $entries[] = [
                'loc' => $this->route('blog.show', $post->locale, ['slug' => $post->slug]),
                'lastmod' => ($post->content_updated_at ?: $post->published_at)->toAtomString(),
                'alternates' => $alternates,
            ];
        }

        return $entries;
    }

    /** @return list<array<string, mixed>> */
    private function categoryEntries(bool $arabic): array
    {
        $postScope = fn ($query) => $query->published()->where('robots', self::INDEXABLE);
        $categories = BlogCategory::query()->where('is_active', true)
            ->whereHas('posts', $postScope)
            ->with(['posts' => fn ($query) => $postScope($query)->select('id', 'blog_category_id', 'locale', 'published_at', 'content_updated_at')])
            ->get();
        $entries = [];
        foreach ($categories as $category) {
            $locales = $category->posts->pluck('locale')->unique()->sort()
                ->when(! $arabic, fn ($items) => $items->filter(fn (string $locale): bool => $locale === 'en'))->values()->all();
            $alternates = $arabic ? $this->alternates(fn (string $locale): string => $this->route('blog.category', $locale, ['slug' => $category->slug]), $locales) : [];
            foreach ($locales as $locale) {
                $latest = $category->posts->where('locale', $locale)
                    ->max(fn ($post) => ($post->content_updated_at ?: $post->published_at)->getTimestamp());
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
