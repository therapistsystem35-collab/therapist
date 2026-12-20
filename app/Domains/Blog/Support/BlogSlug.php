<?php

declare(strict_types=1);

namespace App\Domains\Blog\Support;

use App\Domains\Blog\Models\BlogPost;
use Illuminate\Support\Str;

final class BlogSlug
{
    public const int MAX_LENGTH = 200;

    public static function fromTitle(string $title, string $locale = 'en'): string
    {
        return Str::limit(Str::slug($title, '-', $locale === 'ar' ? 'ar' : 'en'), self::MAX_LENGTH - 6, '');
    }

    /** A slug no other post (trashed ones included) uses: appends -2, -3 … when needed. */
    public static function unique(string $base, ?int $ignorePostId = null): string
    {
        if ($base === '') {
            return '';
        }

        $slug = $base;
        for ($suffix = 2; self::taken($slug, $ignorePostId); $suffix++) {
            $slug = $base.'-'.$suffix;
        }

        return $slug;
    }

    private static function taken(string $slug, ?int $ignorePostId): bool
    {
        // Trashed posts keep their slug (the unique index covers them), so a restore never collides.
        return BlogPost::query()->withTrashed()->where('slug', $slug)
            ->when($ignorePostId !== null, fn ($query) => $query->whereKeyNot($ignorePostId))
            ->exists();
    }
}
