<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Core\Render\SitePage;
use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Services\BlogContentRenderer;
use App\Domains\Blog\Services\PublicBlogService;
use App\Domains\Blog\Support\BlogLocale;
use App\Http\Resources\Blog\BlogArticleResource;
use App\Http\Resources\Blog\BlogIndexResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;

/** The public blog as server-rendered React pages (`blog.index`, `blog.article`). */
final class BlogController extends Controller
{
    public function __construct(
        private readonly PublicBlogService $blog,
        private readonly BlogContentRenderer $renderer,
    ) {}

    public function index(Request $request, string $locale): Response
    {
        return $this->indexPage($locale, self::searchQuery($request), null);
    }

    public function category(Request $request, string $locale, string $slug): Response
    {
        return $this->indexPage($locale, self::searchQuery($request), $this->blog->category($slug));
    }

    /**
     * The post in the reader's language, else in the first language it is written in (the fallback). Another
     * language's slug of a post written in this one, and an old slug, answer 301 to the current URL, so changing a
     * slug keeps its rankings.
     */
    public function article(string $locale, string $slug): Response|RedirectResponse
    {
        $post = $this->blog->article($locale, $slug);
        abort_if($post === null, 404);
        if (is_string($post)) {
            return redirect()->to($post, 301);
        }

        $locales = BlogLocale::switchUrls(
            $locale,
            route('blog.show', ['locale' => $locale, 'slug' => $post->slug]),
            fn (string $other): string => route('blog.show', ['locale' => $other, 'slug' => $post->bestTranslation($other)->slug ?? $post->slug]),
        );

        return SitePage::make('blog.article', BlogArticleResource::make(
            post: $post,
            pageLocale: $locale,
            rendered: $this->renderer->renderWithToc($post),
            related: $this->blog->related($post, $locale),
            alternates: $this->blog->alternates($post),
            locales: $locales,
        ));
    }

    /** A search page is never cached: every query string would get its own entry. */
    private function indexPage(string $locale, string $query, ?BlogCategory $category): Response
    {
        return SitePage::make(
            'blog.index',
            BlogIndexResource::make($locale, $this->blog->index($locale, $query, $category), $query, $category),
            cache: $query === '',
        );
    }

    private static function searchQuery(Request $request): string
    {
        return mb_substr(trim((string) $request->query('q', '')), 0, 100);
    }
}
