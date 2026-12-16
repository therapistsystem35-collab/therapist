<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Core\Render\SitePage;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Services\BlogContentRenderer;
use App\Domains\Blog\Services\PublicBlogService;
use App\Http\Resources\Blog\BlogArticleResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\URL;

/**
 * Admin-only article preview (drafts included), reached through a 30-minute signed URL: the
 * `blog.article` page with `preview: true`. Never indexable and never cacheable.
 */
final class BlogPreviewController extends Controller
{
    public const int TTL_MINUTES = 30;

    public static function urlFor(BlogPost $post): string
    {
        return URL::temporarySignedRoute('blog.preview', now()->addMinutes(self::TTL_MINUTES), ['post' => $post->uuid]);
    }

    /** Always-fresh entry point for the admin "Preview" links; redirects to a new signed URL. */
    public function open(string $post): RedirectResponse
    {
        $model = BlogPost::query()->where('uuid', $post)->firstOrFail();

        return redirect()->to(self::urlFor($model))->withHeaders([
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function __invoke(Request $request, string $post, BlogContentRenderer $renderer, PublicBlogService $blog): Response
    {
        $model = BlogPost::query()->with(['category', 'images', 'featuredImage', 'author', 'blogAuthor'])->where('uuid', $post)->firstOrFail();
        $locale = $model->locale;
        App::setLocale($locale);

        $other = $locale === 'en' ? 'ar' : 'en';
        $arabic = (bool) config('blog.arabic_enabled');
        $translation = $arabic ? $blog->translation($model, $other) : null;
        $locales = [
            $locale => $request->fullUrl(),
            $other => $arabic ? route('blog.index', ['locale' => $other]) : route('public.home', ['locale' => 'ar']),
        ];

        $props = BlogArticleResource::make(
            post: $model,
            rendered: $renderer->renderWithToc($model),
            related: collect(),
            translation: $translation,
            locales: ['en' => $locales['en'], 'ar' => $locales['ar']],
            preview: true,
        );

        return SitePage::make('blog.article', $props, cache: false)->withHeaders([
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'Pragma' => 'no-cache',
            'Expires' => '0',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
        ]);
    }
}
