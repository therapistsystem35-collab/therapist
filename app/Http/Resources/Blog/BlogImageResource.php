<?php

declare(strict_types=1);

namespace App\Http\Resources\Blog;

use App\Domains\Blog\Models\BlogPostImage;
use App\Domains\Blog\Services\BlogContentRenderer;

/**
 * One blog image for resources/js/site/components/content/BlogImage (BlogImageData): the 1600w
 * hero and 800w card variants on the `blog.media` route, the hero size, and the alt text.
 * Same values components/blog-image printed.
 */
final class BlogImageResource
{
    /**
     * @return array{hero: string, card: string, width: int, height: int, alt: string}|null
     */
    public static function make(?BlogPostImage $image): ?array
    {
        if ($image === null) {
            return null;
        }

        $renderer = app(BlogContentRenderer::class);
        $hero = $image->variantDimensions('hero');

        return [
            'hero' => $renderer->imageUrl($image, 'hero'),
            'card' => $renderer->imageUrl($image, 'card'),
            'width' => $hero['width'],
            'height' => $hero['height'],
            'alt' => (string) $image->alt,
        ];
    }
}
