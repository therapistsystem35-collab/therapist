<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * While config('blog.arabic_enabled') is false, Arabic blog URLs 302 to their English equivalent.
 */
final class RedirectArabicBlog
{
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $name = $route?->getName();

        if (config('blog.arabic_enabled') || $route === null || $route->parameter('locale') !== 'ar'
            || ! is_string($name) || ! str_starts_with($name, 'blog.')) {
            return $next($request);
        }

        $slug = (string) $route->parameter('slug');
        $target = match ($name) {
            'blog.feed' => route('blog.feed', ['locale' => 'en']),
            'blog.category' => BlogCategory::query()->where('slug', $slug)->where('is_active', true)->exists()
                ? route('blog.category', ['locale' => 'en', 'slug' => $slug])
                : route('blog.index', ['locale' => 'en']),
            'blog.show' => BlogPost::query()->public()->where('locale', 'en')->where('slug', $slug)->exists()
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
