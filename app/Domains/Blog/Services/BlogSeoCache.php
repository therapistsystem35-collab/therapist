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
            Cache::forget($key);
        }
    }
}
