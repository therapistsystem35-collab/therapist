<?php

use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Support\BlogArticleImporter;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

require_once dirname(__DIR__, 2).'/Support/BlogPages.php';

function toggleBlogPost(User $author, BlogCategory $category, string $locale, string $slug, ?string $group = null): BlogPost
{
    return createBlogPost([
        'uuid' => (string) Str::uuid(), 'translation_group_id' => $group ?? (string) Str::uuid(), 'locale' => $locale,
        'blog_category_id' => $category->id, 'author_id' => $author->id, 'title' => "Title {$slug}", 'slug' => $slug,
        'excerpt' => 'An excerpt.', 'tldr' => 'Summary.', 'body' => 'Body.', 'status' => BlogPostStatus::Published,
        'published_at' => now()->subMinute(), 'robots' => 'index,follow', 'created_by' => $author->id, 'updated_by' => $author->id,
    ]);
}

beforeEach(function (): void {
    Cache::flush();
    // These cases are about Arabic; French has its own switch (FrenchPublicPagesTest, BlogFrenchTest).
    config(['locales.french_enabled' => false]);
    $this->author = User::factory()->create();
    $this->category = BlogCategory::query()->create(['slug' => 'care', 'name_en' => 'Care', 'name_ar' => 'رعاية', 'is_active' => true]);
    $group = (string) Str::uuid();
    $this->en = toggleBlogPost($this->author, $this->category, 'en', 'english-article', $group);
    $this->ar = toggleBlogPost($this->author, $this->category, 'ar', 'english-article-ar', $group);
    $this->arOnly = toggleBlogPost($this->author, $this->category, 'ar', 'arabic-only');
});

describe('arabic disabled', function (): void {
    beforeEach(fn () => config(['blog.arabic_enabled' => false]));

    it('defaults to disabled', function (): void {
        expect(config('blog.arabic_enabled'))->toBeFalse();
        expect((bool) (include base_path('config/blog.php'))['arabic_enabled'])->toBeFalse();
    });

    it('redirects Arabic blog URLs with a 302 to the English equivalent', function (): void {
        $this->get('/ar/blog')->assertStatus(302)->assertRedirect('/en/blog');
        $this->get('/ar/blog/feed')->assertStatus(302)->assertRedirect('/en/blog/feed');
        $this->get('/ar/blog/category/care')->assertStatus(302)->assertRedirect('/en/blog/category/care');
        $this->get('/ar/blog/category/missing')->assertStatus(302)->assertRedirect('/en/blog');
        $this->get('/ar/blog/english-article')->assertStatus(302)->assertRedirect('/en/blog/english-article');
        $this->get('/ar/blog/arabic-only')->assertStatus(302)->assertRedirect('/en/blog');
        $this->get('/ar/blog/unknown')->assertStatus(302)->assertRedirect('/en/blog');
    });

    it('does not set the Arabic locale cookie when redirecting', function (): void {
        $this->get('/ar/blog')->assertCookieMissing('tl_locale');
    });

    it('hides the Blog link from the Arabic nav and footer but not the English ones', function (): void {
        $this->get('/ar/home')->assertOk()->assertDontSee('/ar/blog', false);
        $this->get('/ar/about')->assertOk()->assertDontSee('/ar/blog', false);
        $this->get('/en/home')->assertOk()->assertSee('/en/blog', false);
    });

    it('keeps Arabic blog URLs out of the sitemap and llms.txt', function (): void {
        $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();
        expect($sitemap)->not->toContain('/ar/blog')->and($sitemap)->toContain('/en/blog/english-article')
            ->and($sitemap)->toContain('/en/blog/category/care')
            ->and($sitemap)->not->toMatch('#hreflang="[^"]*"[^>]*/blog#')
            ->and($sitemap)->toContain('/ar/home');

        $llms = $this->get('/llms.txt')->assertOk()->getContent();
        expect($llms)->not->toContain('/ar/blog')->and($llms)->toContain('/en/blog/english-article')
            ->and($llms)->toContain('/en/blog');
    });

    it('renders no hreflang on blog pages and sends the switcher to the Arabic home page', function (): void {
        foreach (['/en/blog' => 'blog.index', '/en/blog/category/care' => 'blog.index', '/en/blog/english-article' => 'blog.article'] as $path => $template) {
            $this->get($path)->assertOk();
            $props = blogRenderedProps($template);
            expect($props['head']['alternates'])->toBe([])
                ->and(json_encode($props, JSON_UNESCAPED_SLASHES))->not->toContain('/ar/blog')
                ->and($props['chrome']['links']['locales']['ar'])->toBe(route('public.home', ['locale' => 'ar']));
        }
    });

    it('still imports an Arabic article: the admin writes every language, the site shows the switched-on ones', function (): void {
        $result = (new BlogArticleImporter)->parse("---\ntitle: Imported\nlanguage: ar\n---\nBody");
        expect($result['values']['locale'])->toBe('ar')->and($result['values']['title'])->toBe('Imported');
    });

    it('never shows an Arabic text on the English blog, not even as a fallback', function (): void {
        $this->get('/en/blog')->assertOk();
        expect(blogIndexTitles(blogRenderedProps('blog.index')))->toBe([$this->en->localize('en')->title]);
        $this->get('/en/blog/arabic-only')->assertNotFound();
        $this->get('/en/blog/english-article-ar')->assertNotFound();
    });

});

describe('arabic enabled', function (): void {
    beforeEach(fn () => config(['blog.arabic_enabled' => true]));

    it('serves Arabic blog pages instead of redirecting', function (): void {
        $this->get('/ar/blog')->assertOk()->assertSee($this->arOnly->title);
        $this->get('/ar/blog/feed')->assertOk();
        $this->get('/ar/blog/category/care')->assertOk();
        $this->get('/ar/blog/arabic-only')->assertOk();
    });

    it('shows the Blog link in the Arabic nav and footer', function (): void {
        $this->get('/ar/home')->assertOk()->assertSee('/ar/blog', false);
    });

    it('includes Arabic blog URLs and hreflang in the sitemap and llms.txt', function (): void {
        $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();
        expect($sitemap)->toContain('/ar/blog/english-article-ar')->and($sitemap)->toContain('hreflang="ar"');

        $llms = $this->get('/llms.txt')->assertOk()->getContent();
        expect($llms)->toContain('/ar/blog')->and($llms)->toContain('/ar/blog/arabic-only');
    });

    it('renders hreflang and links the switcher to the translation', function (): void {
        $this->get('/en/blog/english-article')->assertOk();
        $article = blogRenderedProps('blog.article');
        expect($article['head']['alternates'])->toHaveKey('ar')
            ->and($article['chrome']['links']['locales']['ar'])->toEndWith('/ar/blog/english-article-ar');

        $this->get('/en/blog')->assertOk();
        expect(blogRenderedProps('blog.index')['head']['alternates'])->toHaveKey('ar');
    });

    it('imports the language key', function (): void {
        $result = (new BlogArticleImporter)->parse("---\ntitle: Imported\nlanguage: ar\n---\nBody");
        expect($result['values']['locale'])->toBe('ar');
    });

});
