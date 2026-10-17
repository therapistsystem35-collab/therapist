<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Blog\Repositories\BlogPostRepository;
use App\Domains\Blog\Repositories\Contracts\IBlogPostRepository;
use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Services\BlogSeoCache;
use Illuminate\Support\ServiceProvider;

final class BlogServiceProvider extends ServiceProvider
{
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
    }
}
