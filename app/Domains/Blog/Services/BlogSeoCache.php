<?php

declare(strict_types=1);

namespace App\Domains\Blog\Services;

use Illuminate\Support\Facades\Cache;

final class BlogSeoCache
{
    public const int TTL_SECONDS = 3600;

    public static function forget(): void
    {
        foreach (['blog:sitemap', 'blog:llms', 'blog:feed:en', 'blog:feed:ar'] as $key) {
            foreach (['', ':ar'] as $variant) {
                Cache::forget($key.$variant);
            }
        }
    }

    /** Cache key suffix so the Arabic setting never serves stale output after a config change. */
    public static function variant(): string
    {
        return config('blog.arabic_enabled') ? ':ar' : '';
    }
}
