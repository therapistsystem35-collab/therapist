<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Support\BlogLocale;
use App\Support\Localization\PublicLocale;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A blog URL in a locale without a blog (BlogLocale: Arabic while config('blog.arabic_enabled') is
 * false, French while French is off) 302s to its English equivalent.
 */
final class RedirectArabicBlog
{
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $name = $route?->getName();

        $locale = $route?->parameter('locale');
        // A locale that is switched off is left to SetPublicLocale, which answers 404.
        if ($route === null || ! is_string($locale) || ! PublicLocale::isSupported($locale) || BlogLocale::isEnabled($locale)
            || ! is_string($name) || ! str_starts_with($name, 'blog.')) {
            return $next($request);
        }

        $slug = (string) $route->parameter('slug');
        $target = match ($name) {
            'blog.feed' => route('blog.feed', ['locale' => 'en']),
            'blog.category' => BlogCategory::query()->where('slug', $slug)->where('is_active', true)->exists()
                ? route('blog.category', ['locale' => 'en', 'slug' => $slug])
                : route('blog.index', ['locale' => 'en']),
            // /en/blog/{slug} serves any language's slug of a public post (PublicBlogService::article).
            'blog.show' => BlogPost::query()->public()->whereHas('translations', fn ($text) => $text->whereIn('locale', BlogLocale::enabled())->where('slug', $slug))->exists()
                ? route('blog.show', ['locale' => 'en', 'slug' => $slug])
                : route('blog.index', ['locale' => 'en']),
            default => route('blog.index', ['locale' => 'en']),
        };

        if ($request->getQueryString() !== null) {
            $target .= '?'.$request->getQueryString();
        }

        return redirect($target, Response::HTTP_FOUND);
    }
}
