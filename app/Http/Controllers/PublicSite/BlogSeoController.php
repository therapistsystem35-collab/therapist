<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Services\BlogSeoCache;
use DOMDocument;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;

final class BlogSeoController extends Controller
{
    public function sitemap(): Response
    {
        $xml = Cache::remember('blog:sitemap'.BlogSeoCache::variant(), BlogSeoCache::TTL_SECONDS, fn (): string => $this->buildSitemap());

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function feed(string $locale): Response
    {
        $xml = Cache::remember('blog:feed:'.$locale.BlogSeoCache::variant(), BlogSeoCache::TTL_SECONDS, fn (): string => $this->buildFeed($locale));

        return response($xml, 200, ['Content-Type' => 'application/rss+xml; charset=UTF-8']);
    }

    public function llms(): Response
    {
        $text = Cache::remember('blog:llms'.BlogSeoCache::variant(), BlogSeoCache::TTL_SECONDS, fn (): string => $this->buildLlms());

        return response($text, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    private function buildSitemap(): string
    {
        $base = rtrim((string) config('app.url'), '/');
        $arabic = (bool) config('blog.arabic_enabled');
        $static = [
            ['home', 'weekly', '1.0'], ['about', 'monthly', '0.8'],
            ['contact', 'monthly', '0.7'], ['blog', 'weekly', '0.8'],
            ['policies', 'yearly', '0.4'],
        ];
        $entries = [];
        foreach ($static as [$path, $frequency, $priority]) {
            $locales = ($path === 'blog' && ! $arabic) ? ['en'] : ['en', 'ar'];
            foreach ($locales as $locale) {
                // Blog hreflang only when Arabic blog is enabled (matches post/category entries).
                $alternates = ($path === 'blog' && ! $arabic)
                    ? []
                    : [
                        'en' => "{$base}/en/{$path}",
                        'ar' => "{$base}/ar/{$path}",
                        'x-default' => "{$base}/en/{$path}",
                    ];
                $entries[] = [
                    'loc' => "{$base}/{$locale}/{$path}", 'changefreq' => $frequency, 'priority' => $priority,
                    'alternates' => $alternates,
                ];
            }
        }
        $posts = BlogPost::query()->published()
            ->when(! $arabic, fn ($query) => $query->where('locale', 'en'))
            ->orderBy('translation_group_id')->get();
        $byGroup = $posts->groupBy('translation_group_id');
        foreach ($posts as $post) {
            $translations = $byGroup->get($post->translation_group_id, collect())->keyBy('locale');
            $alternates = $translations->mapWithKeys(fn ($translation) => [
                $translation->locale => "{$base}/{$translation->locale}/blog/{$translation->slug}",
            ])->all();
            if (isset($alternates['en'])) {
                $alternates['x-default'] = $alternates['en'];
            }
            if (! $arabic) {
                $alternates = [];
            }
            $entries[] = [
                'loc' => "{$base}/{$post->locale}/blog/{$post->slug}",
                'lastmod' => ($post->content_updated_at ?: $post->published_at)->toAtomString(),
                'alternates' => $alternates,
            ];
        }

        $categories = BlogCategory::query()->where('is_active', true)
            ->whereHas('posts', fn ($query) => $query->published())
            ->with(['posts' => fn ($query) => $query->published()->select('id', 'blog_category_id', 'locale', 'published_at', 'content_updated_at')])
            ->get();
        foreach ($categories as $category) {
            $locales = $category->posts->pluck('locale')->unique()->sort()
                ->when(! $arabic, fn ($items) => $items->filter(fn (string $locale): bool => $locale === 'en'))->values();
            $alternates = $locales->mapWithKeys(fn (string $locale) => [$locale => "{$base}/{$locale}/blog/category/{$category->slug}"])->all();
            if (isset($alternates['en'])) {
                $alternates['x-default'] = $alternates['en'];
            }
            if (! $arabic) {
                $alternates = [];
            }
            foreach ($locales as $locale) {
                $latest = $category->posts->where('locale', $locale)
                    ->max(fn ($post) => ($post->content_updated_at ?: $post->published_at)->getTimestamp());
                $entries[] = [
                    'loc' => "{$base}/{$locale}/blog/category/{$category->slug}",
                    'lastmod' => date(DATE_ATOM, (int) $latest),
                    'alternates' => $alternates,
                ];
            }
        }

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

    private function buildFeed(string $locale): string
    {
        $posts = BlogPost::query()->published()->where('locale', $locale)
            ->with('author')->orderByDesc('published_at')->limit(20)->get();
        $document = new DOMDocument('1.0', 'UTF-8');
        $document->formatOutput = true;
        $rss = $document->appendChild($document->createElement('rss'));
        $rss->setAttribute('version', '2.0');
        $channel = $rss->appendChild($document->createElement('channel'));
        $channel->appendChild($document->createElement('title'))->appendChild($document->createTextNode(config('app.name').' Blog'));
        $channel->appendChild($document->createElement('link', route('blog.index', ['locale' => $locale])));
        $channel->appendChild($document->createElement('description'))->appendChild($document->createTextNode(__('public/blog.seo_description')));
        $channel->appendChild($document->createElement('language', $locale));
        foreach ($posts as $post) {
            $item = $channel->appendChild($document->createElement('item'));
            $url = route('blog.show', ['locale' => $locale, 'slug' => $post->slug]);
            foreach (['title' => $post->title, 'link' => $url, 'guid' => $url, 'description' => $post->excerpt, 'pubDate' => $post->published_at->toRssString()] as $name => $value) {
                $node = $item->appendChild($document->createElement($name));
                $node->appendChild($document->createTextNode($value));
            }
        }

        return (string) $document->saveXML();
    }

    private function buildLlms(): string
    {
        $base = rtrim((string) config('app.url'), '/');
        $entity = trans('public/entity.one_line', [], 'en');
        $whoFor = trans('public/entity.who_for', [], 'en');
        $notFor = trans('public/entity.not_for', [], 'en');
        $lines = [
            '# TheraLink', '',
            $entity, '',
            '## Entity facts',
            "- Who it's for: {$whoFor}",
            "- Not for: {$notFor}",
            '- Locales: '.trans('public/entity.locales', [], 'en'),
            '- Primary URL: '.trans('public/entity.primary_url', [], 'en'),
            '',
            '## Main pages',
        ];
        $arabic = (bool) config('blog.arabic_enabled');
        $locales = $arabic ? ['en', 'ar'] : ['en'];
        foreach (['en', 'ar'] as $locale) {
            foreach (['home', 'about', 'contact', 'policies', 'blog'] as $path) {
                if ($path === 'blog' && $locale === 'ar' && ! $arabic) {
                    continue;
                }
                $lines[] = "- {$base}/{$locale}/{$path}";
            }
        }
        foreach ($locales as $locale) {
            $lines[] = '';
            $lines[] = '## Latest published posts ('.$locale.')';
            foreach (BlogPost::query()->published()->where('locale', $locale)->orderByDesc('published_at')->limit(20)->get(['title', 'slug']) as $post) {
                $lines[] = "- {$post->title}: {$base}/{$locale}/blog/{$post->slug}";
            }
        }

        return implode("\n", $lines)."\n";
    }
}
