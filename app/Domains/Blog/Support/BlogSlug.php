<?php

declare(strict_types=1);

namespace App\Domains\Blog\Support;

use App\Domains\Blog\Models\BlogPostTranslation;
use Illuminate\Support\Str;

/** Slugs are unique per language: /en/blog/x and /fr/blog/x may be two different posts. */
final class BlogSlug
{
    public const int MAX_LENGTH = 200;

    public static function fromTitle(string $title, string $locale = 'en'): string
    {
        return Str::limit(Str::slug($title, '-', BlogLocale::isContent($locale) ? $locale : 'en'), self::MAX_LENGTH - 6, '');
    }

    /** A slug no other post (trashed ones included) uses in $locale: appends -2, -3 … when needed. */
    public static function unique(string $base, string $locale = 'en', ?int $ignorePostId = null): string
    {
        if ($base === '') {
            return '';
        }

        $slug = $base;
        for ($suffix = 2; self::taken($slug, $locale, $ignorePostId); $suffix++) {
            $slug = $base.'-'.$suffix;
        }

        return $slug;
    }

    public static function taken(string $slug, string $locale, ?int $ignorePostId): bool
    {
        // Trashed posts keep their translations (the unique index covers them), so a restore never collides.
        return BlogPostTranslation::query()->where('locale', $locale)->where('slug', $slug)
            ->when($ignorePostId !== null, fn ($query) => $query->where('blog_post_id', '!=', $ignorePostId))
            ->exists();
    }
}
