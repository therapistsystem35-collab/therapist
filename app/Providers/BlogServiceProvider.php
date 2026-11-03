<?php

declare(strict_types=1);

namespace App\Providers;

use App\Core\Render\SitePageCache;
use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Models\BlogPostImage;
use App\Domains\Blog\Repositories\BlogPostRepository;
use App\Domains\Blog\Repositories\Contracts\IBlogPostRepository;
use App\Domains\Blog\Services\BlogSeoCache;
use Illuminate\Support\ServiceProvider;

final class BlogServiceProvider extends ServiceProvider
{
    /** Site page templates (resources/js/renderer/registry/blog.ts) whose cached HTML shows blog data. */
    public const array PAGES = ['blog.index', 'blog.article'];

    public function register(): void
    {
        $this->app->bind(IBlogPostRepository::class, BlogPostRepository::class);
    }

    public function boot(): void
    {
        foreach ([BlogPost::class, BlogCategory::class] as $model) {
            $model::saved(static fn () => BlogSeoCache::forget());
            $model::deleted(static fn () => BlogSeoCache::forget());
        }

        foreach ([BlogPost::class, BlogCategory::class, BlogPostImage::class] as $model) {
            $model::saved(static fn () => self::forgetPages());
            $model::deleted(static fn () => self::forgetPages());
        }
    }

    private static function forgetPages(): void
    {
        $cache = app(SitePageCache::class);

        foreach (self::PAGES as $page) {
            $cache->forget($page);
        }
    }
}
