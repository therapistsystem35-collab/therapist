<?php

declare(strict_types=1);

namespace App\Providers;

use App\Core\Render\SitePageCache;
use App\Domains\Blog\Models\BlogAuthor;
use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Models\BlogPostImage;
use App\Domains\Blog\Models\BlogPostTranslation;
use App\Domains\Blog\Services\BlogSeoCache;
use Illuminate\Support\ServiceProvider;

final class BlogServiceProvider extends ServiceProvider
{
    /** Site page templates (resources/js/renderer/registry/blog.ts) whose cached HTML shows blog data. */
    public const array PAGES = ['blog.index', 'blog.article'];

    public function boot(): void
    {
        // A post's text lives in its translations, so a saved translation changes the feed, sitemap and pages too.
        foreach ([BlogPost::class, BlogPostTranslation::class, BlogCategory::class] as $model) {
            $model::saved(static fn () => BlogSeoCache::forget());
            $model::deleted(static fn () => BlogSeoCache::forget());
        }
        BlogPost::restored(static fn () => BlogSeoCache::forget());

        foreach ([BlogPost::class, BlogPostTranslation::class, BlogCategory::class, BlogPostImage::class, BlogAuthor::class] as $model) {
            $model::saved(static fn () => self::forgetPages());
            $model::deleted(static fn () => self::forgetPages());
        }
        BlogPost::restored(static fn () => self::forgetPages());
    }

    private static function forgetPages(): void
    {
        $cache = app(SitePageCache::class);

        foreach (self::PAGES as $page) {
            $cache->forget($page);
        }
    }
}
