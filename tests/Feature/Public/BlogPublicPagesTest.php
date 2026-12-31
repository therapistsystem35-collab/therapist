<?php

use App\Core\Render\Interface\IRenderer;
use App\Domains\Blog\Enums\BlogImageRole;
use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Models\BlogPostImage;
use App\Domains\Blog\Services\PublicBlogService;
use App\Domains\Users\Models\User;
use App\Http\Controllers\PublicSite\BlogPreviewController;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

require_once dirname(__DIR__, 2).'/Support/BlogPages.php';

/*
| The public blog pages (`blog.index`, `blog.article`) under FakeRenderer: status codes, redirects
| and the props each page is rendered with. The markup itself is checked against the real renderer
| in tests/Feature/Site/BlogRenderedHtmlTest.php.
*/

function publicBlogPost(User $author, BlogCategory $category, array $overrides = []): BlogPost
{
    static $sequence = 0;
    $sequence++;
    $locale = $overrides['locale'] ?? 'en';
    $title = $overrides['title'] ?? "Public article {$sequence}";

    $post = createBlogPost(array_merge([
        'uuid' => (string) Str::uuid(),
        'translation_group_id' => (string) Str::uuid(),
        'locale' => $locale,
        'blog_category_id' => $category->id,
        'author_id' => $author->id,
        'title' => $title,
        'slug' => Str::slug($title).'-'.$sequence,
        'excerpt' => 'A practical excerpt explaining what readers will learn from this article.',
        'tldr' => implode(' ', array_fill(0, 45, 'helpful')),
        'body' => "## First section\n\nUseful content.\n\n## Second section\n\nMore content.\n\n## Third section\n\nFinal content.",
        'faqs' => [['question' => 'What should I know?', 'answer' => 'Start with the essentials.']],
        'status' => BlogPostStatus::Published,
        'published_at' => now()->subMinutes($sequence),
        'robots' => 'index,follow',
        'created_by' => $author->id,
        'updated_by' => $author->id,
    ], $overrides));

    // A second language of the same post (a shared translation_group_id) shares its cover.
    if ($post->featuredImage()->exists()) {
        return $post;
    }

    BlogPostImage::query()->create([
        'uuid' => (string) Str::uuid(),
        'blog_post_id' => $post->id,
        'role' => BlogImageRole::Featured,
        'storage_prefix' => 'blog/'.$post->uuid.'/featured',
        'width' => 1800,
        'height' => 1200,
        'alt' => 'Physiotherapist helping a patient',
        'byte_size' => 12345,
    ]);

    return $post;
}

function publicBlogCategory(string $slug = 'care'): BlogCategory
{
    return BlogCategory::query()->create(['slug' => $slug, 'name_en' => ucfirst($slug), 'name_ar' => 'رعاية', 'is_active' => true]);
}

beforeEach(function (): void {
    config(['blog.arabic_enabled' => true]);
    Cache::flush();
});

it('renders the index category and article in English and Arabic, listing every post in the reader\'s language or its own', function (): void {
    $author = User::factory()->create(['first_name' => 'Maya', 'last_name' => 'Haddad']);
    $category = BlogCategory::query()->create([
        'slug' => 'patient-care', 'name_en' => 'Patient care', 'name_ar' => 'رعاية المرضى',
        'is_active' => true, 'sort_order' => 1,
    ]);
    $english = publicBlogPost($author, $category, ['title' => 'English movement guide']);
    $arabic = publicBlogPost($author, $category, ['locale' => 'ar', 'title' => 'دليل الحركة العربي']);

    $this->get('/en/blog')->assertOk();
    $props = blogRenderedProps('blog.index');
    // The Arabic-only post is listed too, in Arabic (the fallback), under the English URL.
    expect(blogIndexTitles($props))->toBe([$english->title, $arabic->title])
        ->and($props['featured']['lang'])->toBe('en')
        ->and($props['posts'][0]['lang'])->toBe('ar')
        ->and($props['posts'][0]['dir'])->toBe('rtl')
        ->and($props['posts'][0]['url'])->toBe(route('blog.show', ['locale' => 'en', 'slug' => $arabic->slug]))
        ->and($props['heading'])->toBeNull()
        ->and($props['links']['contact'])->toBe(route('contact.show', ['locale' => 'en']))
        ->and(json_encode($props))->not->toContain('register');

    $this->get('/ar/blog')->assertOk();
    expect(blogIndexTitles(blogRenderedProps('blog.index')))->toBe([$english->title, $arabic->title]);

    $this->get('/en/blog/category/patient-care')->assertOk();
    expect(blogRenderedProps('blog.index')['heading'])->toBe('Patient care');

    $this->get('/ar/blog/category/patient-care')->assertOk();
    expect(blogRenderedProps('blog.index')['heading'])->toBe('رعاية المرضى');

    $this->get('/en/blog/'.$english->slug)->assertOk();
    $article = blogRenderedProps('blog.article');
    expect($article['title'])->toBe($english->title)
        ->and($article['contactUrl'])->toBe(route('contact.show', ['locale' => 'en']))
        ->and($article['byline']['author'])->toBe($author->getDisplayName())
        ->and($article['chrome']['current'])->toBe('blog');

    $this->get('/ar/blog/'.$arabic->slug)->assertOk();
    expect(blogRenderedProps('blog.article')['title'])->toBe($arabic->title);
});

it('redirects locale-less blog paths through the public locale resolver', function (): void {
    $this->withCookie('tl_locale', 'ar')->get('/blog')->assertRedirect('/ar/blog');
    $this->withCookie('tl_locale', 'en')->get('/blog/example')->assertRedirect('/en/blog/example');
});

it('returns 404 for drafts, unknown slugs, inactive categories and pages past the last', function (): void {
    $author = User::factory()->create();
    $active = BlogCategory::query()->create(['slug' => 'active', 'name_en' => 'Active', 'name_ar' => 'نشط', 'is_active' => true]);
    $inactive = BlogCategory::query()->create(['slug' => 'inactive', 'name_en' => 'Inactive', 'name_ar' => 'غير نشط', 'is_active' => false]);
    $draft = publicBlogPost($author, $active, ['title' => 'Draft only', 'status' => BlogPostStatus::Draft, 'published_at' => null]);

    $this->get('/en/blog/'.$draft->slug)->assertNotFound();
    $this->get('/en/blog/no-such-post')->assertNotFound();
    $this->get('/en/blog/category/'.$inactive->slug)->assertNotFound();
    $this->get('/en/blog?page=2')->assertNotFound();
});

it('paginates twelve grid posts with real page URLs', function (): void {
    $author = User::factory()->create();
    $category = publicBlogCategory();
    foreach (range(1, 14) as $number) {
        publicBlogPost($author, $category, ['title' => 'Pagination article '.$number]);
    }

    $this->get('/en/blog')->assertOk();
    $first = blogRenderedProps('blog.index');
    expect($first['pagination']['current'])->toBe(1)
        ->and($first['pagination']['last'])->toBe(2)
        ->and($first['pagination']['urls']['2'])->toContain('page=2')
        ->and(count($first['posts']))->toBe(12);

    $this->get('/en/blog?page=2')->assertOk();
    expect(blogIndexTitles(blogRenderedProps('blog.index')))->toContain('Pagination article 14');

    $this->get('/en/blog?page=3')->assertNotFound();
});

it('builds plain pagination URLs even when another test leaked a Livewire paginator view', function (): void {
    $author = User::factory()->create();
    $category = publicBlogCategory();
    foreach (range(1, 14) as $number) {
        publicBlogPost($author, $category, ['title' => 'Leak article '.$number]);
    }

    Paginator::defaultView('livewire::tailwind');

    try {
        $this->get('/en/blog')->assertOk()->assertDontSee('wire:click', false);
        expect(blogRenderedProps('blog.index')['pagination']['urls']['2'])->toContain('page=2');
    } finally {
        Paginator::defaultView('pagination::tailwind');
    }
});

it('caps search input, keeps it out of the cache and marks search results noindex', function (): void {
    $author = User::factory()->create();
    $category = publicBlogCategory();
    publicBlogPost($author, $category, ['title' => 'A 100% useful guide']);

    $query = '%_ <script>alert(1)</script>'.str_repeat('x', 200);
    $this->get('/en/blog?q='.urlencode($query))->assertOk();
    $props = blogRenderedProps('blog.index');
    expect($props['head']['robots'])->toBe('noindex,follow')
        ->and($props['search']['query'])->toBe(mb_substr($query, 0, 100))
        ->and($props['search']['action'])->toBe(route('blog.index', ['locale' => 'en']));

    $this->get('/en/blog?q='.urlencode($query))->assertOk();
    expect(array_filter(app(IRenderer::class)->rendered(), fn (array $call): bool => $call['template'] === 'blog.index'))->toHaveCount(2);

    $this->get('/en/blog')->assertOk();
    expect(blogRenderedProps('blog.index')['head']['robots'])->toBe('index,follow');
});

it('maps locale switching and hreflang only to a published translation', function (): void {
    $author = User::factory()->create();
    $category = publicBlogCategory();
    $group = (string) Str::uuid();
    $english = publicBlogPost($author, $category, ['title' => 'Translated guide', 'translation_group_id' => $group]);

    $this->get('/en/blog/'.$english->slug)->assertOk();
    $without = blogRenderedProps('blog.article');
    // No Arabic version: the switcher opens the same post on the Arabic blog (in English), and no hreflang names Arabic.
    expect($without['chrome']['links']['locales']['ar'])->toBe(route('blog.show', ['locale' => 'ar', 'slug' => $english->slug]))
        ->and($without['head']['alternates'])->not->toHaveKey('ar');

    $arabic = publicBlogPost($author, $category, ['locale' => 'ar', 'title' => 'الدليل المترجم', 'translation_group_id' => $group]);
    $this->get('/en/blog/'.$english->slug)->assertOk();
    $with = blogRenderedProps('blog.article');
    $arabicUrl = route('blog.show', ['locale' => 'ar', 'slug' => $arabic->slug]);
    expect($with['chrome']['links']['locales']['ar'])->toBe($arabicUrl)
        ->and($with['head']['alternates'])->toMatchArray(['ar' => $arabicUrl, 'x-default' => route('blog.show', ['locale' => 'en', 'slug' => $english->slug])]);
});

it('passes the table of contents and faqs to the article page', function (): void {
    $author = User::factory()->create();
    $category = publicBlogCategory();
    $withToc = publicBlogPost($author, $category, ['title' => 'Three headings']);
    $withoutToc = publicBlogPost($author, $category, ['title' => 'Two headings', 'body' => "## One\n\nText\n\n## Two\n\nText"]);

    $this->get('/en/blog/'.$withToc->slug)->assertOk();
    $props = blogRenderedProps('blog.article');
    expect(array_column($props['toc'], 'id'))->toBe(['first-section', 'second-section', 'third-section'])
        ->and($props['bodyHtml'])->toContain('id="first-section"')
        ->and($props['faqs'])->toEqual([['question' => 'What should I know?', 'answer' => 'Start with the essentials.']]);

    $this->get('/en/blog/'.$withoutToc->slug)->assertOk();
    expect(blogRenderedProps('blog.article')['toc'])->toHaveCount(2);
});

it('limits related posts by category, puts the reader\'s language first and excludes the current post', function (): void {
    $author = User::factory()->create();
    $category = publicBlogCategory();
    $other = publicBlogCategory('business');
    $current = publicBlogPost($author, $category, ['title' => 'Current unique title']);
    $related = publicBlogPost($author, $category, ['title' => 'Related unique title']);
    $arabic = publicBlogPost($author, $category, ['locale' => 'ar', 'title' => 'Arabic only unique title']);
    publicBlogPost($author, $other, ['title' => 'Wrong category unique title']);

    $this->get('/en/blog/'.$current->slug)->assertOk();
    expect(array_column(blogRenderedProps('blog.article')['related'], 'title'))->toBe([$related->title, $arabic->title]);
    expect(array_column(blogRenderedProps('blog.article')['related'], 'lang'))->toBe(['en', 'ar']);

    // On the Arabic blog the Arabic post comes first, though it is older.
    $this->get('/ar/blog/'.$current->slug)->assertOk();
    expect(array_column(blogRenderedProps('blog.article')['related'], 'title'))->toBe([$arabic->title, $related->title]);
    expect(app(PublicBlogService::class)->related($current, 'en')->modelKeys())
        ->toContain($related->id)
        ->not->toContain($current->id);
});

it('passes the same responsive image data to the index and the article', function (): void {
    $author = User::factory()->create();
    $category = publicBlogCategory();
    $post = publicBlogPost($author, $category);

    $this->get('/en/blog')->assertOk();
    $image = blogRenderedProps('blog.index')['featured']['image'];
    expect($image)->toMatchArray(['width' => 1600, 'height' => 1067, 'alt' => 'Physiotherapist helping a patient'])
        ->and($image['hero'])->toEndWith('/hero.webp')
        ->and($image['card'])->toEndWith('/card.webp');

    $this->get('/en/blog/'.$post->slug)->assertOk();
    expect(blogRenderedProps('blog.article')['cover'])->toBe($image);
});

it('wraps markdown tables in a scroll region with a hint', function (): void {
    $author = User::factory()->create();
    $category = publicBlogCategory();
    $post = publicBlogPost($author, $category, ['title' => 'Table article', 'body' => "## One\n\n| A | B |\n|---|---|\n| 1 | 2 |\n\n## Two\n\nx\n\n## Three\n\nx"]);

    $this->get('/en/blog/'.$post->slug)->assertOk();
    $html = blogRenderedProps('blog.article')['bodyHtml'];

    expect(substr_count($html, 'data-blog-table-scroll'))->toBe(1)
        ->and($html)->toContain('data-blog-table-hint')->toContain('Swipe to see the whole table')
        ->and($html)->toContain('role="region"')
        ->and($html)->not->toContain('tl-article__');
});

it('serves Arabic pages as rtl documents', function (): void {
    $author = User::factory()->create();
    $category = publicBlogCategory();
    $post = publicBlogPost($author, $category, ['locale' => 'ar', 'title' => 'مقال عربي']);

    $this->get('/ar/blog')->assertOk()->assertSee('dir="rtl"', false)->assertSee('lang="ar"', false);
    $this->get('/ar/blog/'.$post->slug)->assertOk()->assertSee('dir="rtl"', false);
    app(IRenderer::class)->assertRendered('blog.article', fn (array $props): bool => $props['title'] === 'مقال عربي');
});

it('serves the admin preview as a noindex, uncached article page', function (): void {
    $author = User::factory()->create();
    $category = publicBlogCategory();
    $draft = publicBlogPost($author, $category, ['title' => 'Preview draft', 'status' => BlogPostStatus::Draft, 'published_at' => null]);
    $url = BlogPreviewController::urlFor($draft);
    $this->actingAs(User::factory()->admin()->create());

    $response = $this->get($url)->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    $props = blogRenderedProps('blog.article');
    expect($props['preview'])->toBeTrue()
        ->and($props['head']['robots'])->toBe('noindex,nofollow')
        ->and($props['byline']['draft'])->toBeTrue()
        ->and($props['related'])->toBe([]);

    $this->get($url)->assertOk();
    expect(array_filter(app(IRenderer::class)->rendered(), fn (array $call): bool => $call['template'] === 'blog.article'))->toHaveCount(2);
});

it('re-renders the blog pages after a post or category changes', function (): void {
    $author = User::factory()->create();
    $category = publicBlogCategory();
    $post = publicBlogPost($author, $category, ['title' => 'Cached title']);
    $renders = fn (string $template): int => count(array_filter(app(IRenderer::class)->rendered(), fn (array $call): bool => $call['template'] === $template));

    $this->get('/en/blog')->assertOk();
    $this->get('/en/blog/'.$post->slug)->assertOk();
    $this->get('/en/blog')->assertOk();
    $this->get('/en/blog/'.$post->slug)->assertOk();
    expect($renders('blog.index'))->toBe(1)->and($renders('blog.article'))->toBe(1);

    updateBlogText($post, ['title' => 'Edited title']);
    $this->get('/en/blog')->assertOk();
    $this->get('/en/blog/'.$post->slug)->assertOk();
    expect($renders('blog.index'))->toBe(2)->and($renders('blog.article'))->toBe(2)
        ->and(blogRenderedProps('blog.article')['title'])->toBe('Edited title');

    $category->update(['name_en' => 'Renamed']);
    $this->get('/en/blog')->assertOk();
    expect($renders('blog.index'))->toBe(3)
        ->and(blogRenderedProps('blog.index')['featured']['category'])->toBe('Renamed');

    $post->featuredImage->update(['alt' => 'New alt']);
    $this->get('/en/blog')->assertOk();
    expect($renders('blog.index'))->toBe(4);

    $post->delete();
    $this->get('/en/blog')->assertOk();
    expect($renders('blog.index'))->toBe(5)->and(blogRenderedProps('blog.index')['featured'])->toBeNull();
});

it('renders an article with several pictures under strict lazy loading', function (): void {
    // Regression: the body renderer read each picture's post one by one, which strict mode (local) answers with a 500.
    $author = User::factory()->create();
    $post = publicBlogPost($author, publicBlogCategory(), ['title' => 'Two pictures']);
    BlogPostImage::query()->create([
        'uuid' => (string) Str::uuid(), 'blog_post_id' => $post->id, 'role' => BlogImageRole::Inline,
        'storage_prefix' => 'blog/'.$post->uuid.'/inline', 'width' => 800, 'height' => 600, 'alt' => 'Inline', 'byte_size' => 1,
    ]);

    Model::preventLazyLoading();
    try {
        $this->get('/en/blog/'.$post->slug)->assertOk();
    } finally {
        Model::preventLazyLoading(false);
    }
});

