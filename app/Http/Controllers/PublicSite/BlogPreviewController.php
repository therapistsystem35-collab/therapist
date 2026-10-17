<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Services\BlogContentRenderer;
use App\Domains\Blog\Services\PublicBlogService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\URL;
use Illuminate\Http\Response;

/**
 * Admin-only article preview (drafts included), reached through a 30-minute signed URL.
 * Never indexable and never cacheable.
 */
final class BlogPreviewController extends Controller
{
    public const int TTL_MINUTES = 30;

    public static function urlFor(BlogPost $post): string
    {
        return URL::temporarySignedRoute('blog.preview', now()->addMinutes(self::TTL_MINUTES), ['post' => $post->uuid]);
    }

    /** Always-fresh entry point for the admin "Preview" links; redirects to a new signed URL. */
    public function open(string $post): \Illuminate\Http\RedirectResponse
    {
        $model = BlogPost::query()->where('uuid', $post)->firstOrFail();

        return redirect()->to(self::urlFor($model))->withHeaders([
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function __invoke(Request $request, string $post, BlogContentRenderer $renderer, PublicBlogService $blog): Response
    {
        $model = BlogPost::query()->with(['category', 'images', 'featuredImage', 'author'])->where('uuid', $post)->firstOrFail();
        $locale = $model->locale;
        App::setLocale($locale);
        view()->share(['locale' => $locale, 'direction' => $locale === 'ar' ? 'rtl' : 'ltr']);

        $rendered = $renderer->renderWithToc($model);
        $other = $locale === 'en' ? 'ar' : 'en';
        $arabic = (bool) config('blog.arabic_enabled');
        $translation = $arabic ? $blog->translation($model, $other) : null;

        $html = view('public.blog.show', [
            'post' => $model,
            'renderedBody' => $rendered['html'],
            'toc' => $rendered['toc'],
            'relatedPosts' => collect(),
            'translation' => $translation,
            'isPreview' => true,
            'publicLocaleUrls' => [
                $locale => $request->fullUrl(),
                $other => $arabic ? route('blog.index', ['locale' => $other]) : route('public.home', ['locale' => 'ar']),
            ],
        ])->render();

        return response($html)->withHeaders([
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'Pragma' => 'no-cache',
            'Expires' => '0',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
        ]);
    }
}
