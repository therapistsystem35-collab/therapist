<?php

declare(strict_types=1);

namespace App\Domains\Blog\Support;

/**
 * What a post still needs before it can be published. The admin form mirrors this list
 * client-side for instant feedback; publishing always re-checks it on the server.
 */
final class BlogPublishChecklist
{
    public const int TLDR_MIN_WORDS = 40;

    public const int TLDR_MAX_WORDS = 60;

    /** @return array<string,string> field key => friendly label */
    public static function items(): array
    {
        return [
            'title' => 'Title',
            'body' => 'Body',
            'category' => 'Category',
            'featured_image' => 'Cover image with alt text',
        ];
    }

    /**
     * @param  array<string,mixed>  $state
     * @return list<string> keys of the missing items
     */
    public static function missing(array $state, bool $hasFeaturedImage, string $featuredAlt): array
    {
        $missing = [];
        foreach (['title', 'body'] as $key) {
            $value = trim((string) ($state[$key] ?? ''));
            if ($value === '') {
                $missing[] = $key;
            }
        }
        if (! filled($state['blog_category_id'] ?? null)) {
            $missing[] = 'category';
        }
        if (! $hasFeaturedImage || trim($featuredAlt) === '') {
            $missing[] = 'featured_image';
        }

        return $missing;
    }

    /** @param list<string> $missing */
    public static function describe(array $missing): string
    {
        $labels = array_map(static fn (string $key): string => strtolower(self::items()[$key] ?? $key), $missing);

        return $labels === [] ? '' : 'Still needed: '.implode(', ', $labels).'.';
    }
}
