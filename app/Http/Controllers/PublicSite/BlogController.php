<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Core\Render\SitePage;
use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Services\BlogContentRenderer;
use App\Domains\Blog\Services\PublicBlogService;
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

    /** An old slug of a post answers 301 to its current URL, so changing a slug keeps its rankings. */
    public function article(string $locale, string $slug): Response|RedirectResponse
    {
        $post = $this->blog->article($locale, $slug);
        if ($post === null) {
            $target = $this->blog->redirectFor($locale, $slug);
            abort_if($target === null, 404);

            return redirect()->to($target, 301);
        }
        $arabic = (bool) config('blog.arabic_enabled');
        $otherLocale = $locale === 'en' ? 'ar' : 'en';
        $translation = $arabic ? $this->blog->translation($post, $otherLocale) : null;

        $locales = [
            $locale => route('blog.show', ['locale' => $locale, 'slug' => $post->slug]),
            $otherLocale => match (true) {
                ! $arabic => route('public.home', ['locale' => 'ar']),
                $translation !== null => route('blog.show', ['locale' => $otherLocale, 'slug' => $translation->slug]),
                default => route('blog.index', ['locale' => $otherLocale]),
            },
        ];

        return SitePage::make('blog.article', BlogArticleResource::make(
            post: $post,
            rendered: $this->renderer->renderWithToc($post),
            related: $this->blog->related($post),
            translation: $translation,
            locales: ['en' => $locales['en'], 'ar' => $locales['ar']],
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
