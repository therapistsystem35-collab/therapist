<?php

declare(strict_types=1);

namespace App\Http\Resources\Blog;

use App\Core\Support\DisplayDate;
use App\Domains\Blog\Models\BlogPost;
use Carbon\CarbonInterface;

/**
 * One post in a blog grid (resources/js/site/components/content/BlogCard, BlogCardPost), with the
 * author for the featured post. Dates are formatted here, in the page locale.
 */
final class BlogCardResource
{
    /**
     * @return array{url: string, title: string, excerpt: string, category: string|null, image: array<string, mixed>|null, published: array{iso: string, label: string}, minutes: int, author: string}
     */
    public static function make(BlogPost $post, string $locale): array
    {
        return [
            'url' => route('blog.show', ['locale' => $post->locale, 'slug' => $post->slug]),
            'title' => (string) $post->title,
            'excerpt' => (string) $post->excerpt,
            'category' => $post->category?->{'name_'.$locale},
            // The image's post is this post: set it, so each card does not query it again.
            'image' => BlogImageResource::make($post->featuredImage?->setRelation('post', $post)),
            'published' => self::date($post->published_at ?? $post->created_at, $locale),
            'minutes' => $post->readingTime(),
            'author' => $post->bylineName(),
        ];
    }

    /**
     * @return array{iso: string, label: string}
     */
    public static function date(CarbonInterface $date, string $locale): array
    {
        return ['iso' => $date->toAtomString(), 'label' => $date->locale($locale)->translatedFormat(DisplayDate::FORMAT)];
    }
}
