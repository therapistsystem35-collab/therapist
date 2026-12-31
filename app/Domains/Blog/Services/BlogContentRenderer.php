<?php

declare(strict_types=1);

namespace App\Domains\Blog\Services;

use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Models\BlogPostImage;
use DOMDocument;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

final class BlogContentRenderer
{
    public function render(BlogPost $post): HtmlString
    {
        // Each picture's address needs its post's uuid: hand it the post, so it is not loaded again per picture.
        $allowed = $post->images->flatMap(
            fn (BlogPostImage $image): array => [
                $this->imageUrl($image->setRelation('post', $post), 'hero'),
                $this->imageUrl($image, 'card'),
            ],
        )->all();

        $markdown = preg_replace_callback(
            '/!\[([^\]]*)\]\(([^\s\)]+)(?:\s+["\'][^"\']*["\'])?\)/u',
            static fn (array $match): string => in_array($match[2], $allowed, true) ? $match[0] : '',
            $post->body,
        ) ?? '';

        $html = Str::markdown($markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);

        return new HtmlString($this->enhanceDocument($html, $post)['html']);
    }

    /** @return array{html:HtmlString,toc:list<array{id:string,title:string}>} */
    public function renderWithToc(BlogPost $post): array
    {
        $rendered = $this->enhanceDocument((string) $this->render($post));

        return ['html' => new HtmlString($rendered['html']), 'toc' => $rendered['toc']];
    }

    public function imageUrl(BlogPostImage $image, string $variant = 'hero'): string
    {
        return route('blog.media', [
            'postUuid' => $image->post->uuid,
            'imageUuid' => $image->uuid,
            'variant' => $variant,
        ]);
    }

    /** @return array{html:string,toc:list<array{id:string,title:string}>} */
    private function enhanceDocument(string $html, ?BlogPost $post = null): array
    {
        if (! str_contains($html, '<h2') && ! str_contains($html, '<img') && ! str_contains($html, '<table')) {
            return ['html' => $html, 'toc' => []];
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8" ?><div id="blog-root">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $used = [];
        $toc = [];

        foreach ($document->getElementsByTagName('h2') as $heading) {
            $title = trim($heading->textContent);
            $base = Str::slug($title) ?: 'section';
            $id = $base;
            for ($suffix = 2; isset($used[$id]); $suffix++) {
                $id = $base.'-'.$suffix;
            }
            $used[$id] = true;
            $heading->setAttribute('id', $id);
            $toc[] = ['id' => $id, 'title' => $title];
        }

        foreach (iterator_to_array($document->getElementsByTagName('table')) as $table) {
            if ($table->parentNode instanceof \DOMElement && $table->parentNode->hasAttribute('data-blog-table-scroll')) {
                continue;
            }
            // Styled by resources/js/site/blog/ArticleBody.tsx.
            $outer = $document->createElement('div');
            $outer->setAttribute('data-blog-table', '');
            $hint = $document->createElement('p', htmlspecialchars(__('blog.table_scroll_hint')));
            $hint->setAttribute('data-blog-table-hint', '');
            $hint->setAttribute('aria-hidden', 'true');
            $wrapper = $document->createElement('div');
            $wrapper->setAttribute('data-blog-table-scroll', '');
            $wrapper->setAttribute('role', 'region');
            $wrapper->setAttribute('tabindex', '0');
            $wrapper->setAttribute('aria-label', __('blog.table_label'));
            $table->parentNode?->replaceChild($outer, $table);
            $outer->appendChild($hint);
            $outer->appendChild($wrapper);
            $wrapper->appendChild($table);
        }

        if ($post !== null) {
            $imagesByUrl = [];
            foreach ($post->images as $image) {
                $imagesByUrl[$this->imageUrl($image, 'hero')] = $image;
                $imagesByUrl[$this->imageUrl($image, 'card')] = $image;
            }
            foreach ($document->getElementsByTagName('img') as $element) {
                $image = $imagesByUrl[$element->getAttribute('src')] ?? null;
                if ($image === null) {
                    continue;
                }
                $dimensions = $image->variantDimensions('hero');
                $element->setAttribute('width', (string) $dimensions['width']);
                $element->setAttribute('height', (string) $dimensions['height']);
                $element->setAttribute('srcset', $this->imageUrl($image, 'card').' 800w, '.$this->imageUrl($image, 'hero').' 1600w');
                $element->setAttribute('sizes', '(min-width: 1024px) 46rem, 100vw');
                $element->setAttribute('loading', 'lazy');
                $element->setAttribute('decoding', 'async');
            }
        }

        $root = $document->getElementById('blog-root');
        $output = '';
        foreach ($root?->childNodes ?? [] as $node) {
            $output .= $document->saveHTML($node);
        }

        return ['html' => $output, 'toc' => $toc];
    }
}
