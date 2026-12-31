<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Models\BlogPostTranslation;
use App\Domains\Blog\Services\BlogSeoCache;
use App\Domains\Blog\Support\BlogLocale;
use App\Support\Localization\PublicLocale;
use DOMDocument;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;

final class BlogSeoController extends Controller
{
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

    private function buildFeed(string $locale): string
    {
        // The feed lists what the blog index lists: every post, in this language when it is written in it.
        $posts = BlogPost::query()->public()->whereHas('translations')
            ->with('translations')->orderByDesc('published_at')->limit(20)->get()
            ->each(fn (BlogPost $post) => $post->localize($locale));
        $document = new DOMDocument('1.0', 'UTF-8');
        $document->formatOutput = true;
        $rss = $document->appendChild($document->createElement('rss'));
        $rss->setAttribute('version', '2.0');
        $channel = $rss->appendChild($document->createElement('channel'));
        $channel->appendChild($document->createElement('title'))->appendChild($document->createTextNode(config('app.name').' Blog'));
        $channel->appendChild($document->createElement('link', route('blog.index', ['locale' => $locale])));
        $channel->appendChild($document->createElement('description'))->appendChild($document->createTextNode(__('blog.seo_description')));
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
        $lines = [
            '# TheraLink', '',
            'TheraLink is a physiotherapy practice management platform built in Lebanon.', '',
            '## Main pages',
        ];
        $locales = BlogLocale::enabled();
        foreach (PublicLocale::supported() as $locale) {
            foreach (['home', 'about', 'contact', 'policies', 'blog'] as $path) {
                if ($path === 'blog' && ! BlogLocale::isEnabled($locale)) {
                    continue;
                }
                $lines[] = "- {$base}/{$locale}/{$path}";
            }
        }
        foreach ($locales as $locale) {
            $lines[] = '';
            $lines[] = '## Latest published posts ('.$locale.')';
            $texts = BlogPostTranslation::query()->where('blog_post_translations.locale', $locale)
                ->whereIn('blog_post_id', BlogPost::query()->public()->select('id'))
                ->join('blog_posts', 'blog_posts.id', '=', 'blog_post_translations.blog_post_id')
                ->orderByDesc('blog_posts.published_at')->limit(20)
                ->get(['blog_post_translations.title', 'blog_post_translations.slug']);
            foreach ($texts as $text) {
                $lines[] = "- {$text->title}: {$base}/{$locale}/blog/{$text->slug}";
            }
        }

        return implode("\n", $lines)."\n";
    }
}
