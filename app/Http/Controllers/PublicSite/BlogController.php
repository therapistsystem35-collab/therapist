<?php

declare(strict_types=1);

namespace App\Http\Controllers\PublicSite;

use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Services\BlogContentRenderer;
use App\Domains\Blog\Services\PublicBlogService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;

final class BlogController extends Controller
{
    public function __construct(
        private readonly PublicBlogService $blog,
        private readonly BlogContentRenderer $renderer,
    ) {}

    public function index(Request $request, string $locale): View
    {
        $query = mb_substr(trim((string) $request->query('q', '')), 0, 100);

        return $this->indexView($locale, $query, null);
    }

    public function category(Request $request, string $locale, string $slug): View
    {
        $category = $this->blog->category($slug);
        $query = mb_substr(trim((string) $request->query('q', '')), 0, 100);

        return $this->indexView($locale, $query, $category);
    }

    public function article(string $locale, string $slug): View
    {
        $post = $this->blog->article($locale, $slug);
        $arabic = (bool) config('blog.arabic_enabled');
        $otherLocale = $locale === 'en' ? 'ar' : 'en';
        $translation = $arabic ? $this->blog->translation($post, $otherLocale) : null;
        $rendered = $this->renderer->renderWithToc($post);

        return view('public.blog.show', [
            'post' => $post,
            'renderedBody' => $rendered['html'],
            'toc' => $rendered['toc'],
            'relatedPosts' => $this->blog->related($post),
            'translation' => $translation,
            'publicLocaleUrls' => [
                $locale => route('blog.show', ['locale' => $locale, 'slug' => $post->slug]),
                $otherLocale => match (true) {
                    ! $arabic => route('public.home', ['locale' => 'ar']),
                    $translation !== null => route('blog.show', ['locale' => $otherLocale, 'slug' => $translation->slug]),
                    default => route('blog.index', ['locale' => $otherLocale]),
                },
            ],
        ]);
    }

    private function indexView(string $locale, string $query, ?BlogCategory $category): View
    {
        return view('public.blog.index', [
            ...$this->blog->index($locale, $query, $category),
            'searchQuery' => $query,
            'activeCategory' => $category,
            'publicLocaleUrls' => [
                'en' => $category ? route('blog.category', ['locale' => 'en', 'slug' => $category->slug]) : route('blog.index', ['locale' => 'en']),
                'ar' => match (true) {
                    ! config('blog.arabic_enabled') => route('public.home', ['locale' => 'ar']),
                    $category !== null => route('blog.category', ['locale' => 'ar', 'slug' => $category->slug]),
                    default => route('blog.index', ['locale' => 'ar']),
                },
            ],
        ]);
    }
}
