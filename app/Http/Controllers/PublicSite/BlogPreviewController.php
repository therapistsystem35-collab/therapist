<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Core\Render\SitePage;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Services\BlogContentRenderer;
use App\Domains\Blog\Support\BlogLocale;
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

    public static function urlFor(BlogPost $post, ?string $language = null): string
    {
        return URL::temporarySignedRoute('blog.preview', now()->addMinutes(self::TTL_MINUTES), array_filter(['post' => $post->uuid, 'lang' => $language]));
    }

    /** Always-fresh entry point for the admin "Preview" links; redirects to a new signed URL (`?lang=` picks the language). */
    public function open(Request $request, string $post): RedirectResponse
    {
        $model = BlogPost::query()->where('uuid', $post)->firstOrFail();
        $language = (string) $request->query('lang', '');

        return redirect()->to(self::urlFor($model, BlogLocale::isContent($language) ? $language : null))->withHeaders([
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function __invoke(Request $request, string $post, BlogContentRenderer $renderer): Response
    {
        $model = BlogPost::query()->with(['category', 'images', 'featuredImage', 'author', 'blogAuthor', 'translations'])->where('uuid', $post)->firstOrFail();
        abort_if($model->translations->isEmpty(), 404);
        // The language the editor previews (`?lang=`), else the post's first; a language it is not written in shows the fallback.
        $language = (string) $request->query('lang', '');
        $locale = BlogLocale::isContent($language) ? $language : $model->languages()[0];
        $model->localize($locale);
        App::setLocale($locale);

        $locales = BlogLocale::switchUrls($locale, $request->fullUrl(), fn (string $code): string => route('blog.index', ['locale' => $code]));

        $props = BlogArticleResource::make(
            post: $model,
            pageLocale: $locale,
            rendered: $renderer->renderWithToc($model),
            related: collect(),
            alternates: [],
            locales: $locales,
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
