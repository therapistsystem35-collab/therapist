<?php

use App\Domains\Blog\Enums\BlogImageRole;
use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Models\BlogPostImage;
use App\Domains\Users\Models\User;
use Illuminate\Support\Str;

function publicBlogPost(User $author, BlogCategory $category, array $overrides = []): BlogPost
{
    static $sequence = 0;
    $sequence++;
    $locale = $overrides['locale'] ?? 'en';
    $title = $overrides['title'] ?? "Public article {$sequence}";

    $post = BlogPost::query()->create(array_merge([
        'uuid' => (string) Str::uuid(),
        'translation_group_id' => (string) Str::uuid(),
        'locale' => $locale,
        'blog_category_id' => $category->id,
        'author_id' => $author->id,
        'title' => $title,
        'slug' => Str::slug($title).'-'.$sequence,
        'excerpt' => 'A practical excerpt explaining what readers will learn from this article.',
        'summary' => implode(' ', array_fill(0, 45, 'helpful')),
        'body' => "## First section\n\nUseful content.\n\n## Second section\n\nMore content.\n\n## Third section\n\nFinal content.",
        'faqs' => [['question' => 'What should I know?', 'answer' => 'Start with the essentials.']],
        'status' => BlogPostStatus::Published,
        'published_at' => now()->subMinutes($sequence),
        'robots' => 'index,follow',
        'created_by' => $author->id,
        'updated_by' => $author->id,
    ], $overrides));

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

beforeEach(function (): void {
    config(['blog.arabic_enabled' => true]);
});

it('renders the index category and article in English and Arabic', function (): void {
    $author = User::factory()->create(['first_name' => 'Maya', 'last_name' => 'Haddad']);
    $category = BlogCategory::query()->create([
        'slug' => 'patient-care', 'name_en' => 'Patient care', 'name_ar' => 'رعاية المرضى',
        'is_active' => true, 'sort_order' => 1,
    ]);
    $english = publicBlogPost($author, $category, ['title' => 'English movement guide']);
    $arabic = publicBlogPost($author, $category, ['locale' => 'ar', 'title' => 'دليل الحركة العربي']);

    $this->get('/en/blog')->assertOk()
        ->assertSee($english->title)
        ->assertDontSee($arabic->title)
        ->assertSee('href="'.route('contact.show', ['locale' => 'en']).'"', false)
        ->assertDontSee('href="'.url('/register').'"', false);
    $this->get('/ar/blog')->assertOk()->assertSee($arabic->title)->assertDontSee($english->title);
    $this->get('/en/blog/category/patient-care')->assertOk()->assertSee('Patient care');
    $this->get('/ar/blog/category/patient-care')->assertOk()->assertSee('رعاية المرضى');
    $this->get('/en/blog/'.$english->slug)->assertOk()
        ->assertSee($english->title)
        ->assertSee('href="'.route('contact.show', ['locale' => 'en']).'"', false)
        ->assertDontSee('href="'.url('/register').'"', false);
    $this->get('/ar/blog/'.$arabic->slug)->assertOk()->assertSee($arabic->title);
});

it('redirects locale-less blog paths through the public locale resolver', function (): void {
    $this->withCookie('tl_locale', 'ar')->get('/blog')->assertRedirect('/ar/blog');
    $this->withCookie('tl_locale', 'en')->get('/blog/example')->assertRedirect('/en/blog/example');
});

it('returns 404 for drafts other locale slugs inactive categories and pages past the last', function (): void {
    $author = User::factory()->create();
    $active = BlogCategory::query()->create(['slug' => 'active', 'name_en' => 'Active', 'name_ar' => 'نشط', 'is_active' => true]);
    $inactive = BlogCategory::query()->create(['slug' => 'inactive', 'name_en' => 'Inactive', 'name_ar' => 'غير نشط', 'is_active' => false]);
    $draft = publicBlogPost($author, $active, ['title' => 'Draft only', 'status' => BlogPostStatus::Draft, 'published_at' => null]);
    $arabic = publicBlogPost($author, $active, ['locale' => 'ar', 'title' => 'Arabic only']);

    $this->get('/en/blog/'.$draft->slug)->assertNotFound();
    $this->get('/en/blog/'.$arabic->slug)->assertNotFound();
    $this->get('/en/blog/category/'.$inactive->slug)->assertNotFound();
    $this->get('/en/blog?page=2')->assertNotFound();
});

it('paginates twelve grid posts with real page URLs', function (): void {
    $author = User::factory()->create();
    $category = BlogCategory::query()->create(['slug' => 'care', 'name_en' => 'Care', 'name_ar' => 'رعاية', 'is_active' => true]);
    foreach (range(1, 14) as $number) {
        publicBlogPost($author, $category, ['title' => 'Pagination article '.$number]);
    }

    $this->get('/en/blog')->assertOk()->assertSee('page=2', false);
    $this->get('/en/blog?page=2')->assertOk()->assertSee('Pagination article 14');
    $this->get('/en/blog?page=3')->assertNotFound();
});

it('renders plain pagination links even when another test leaked a Livewire paginator view', function (): void {
    $author = User::factory()->create();
    $category = BlogCategory::query()->create(['slug' => 'care', 'name_en' => 'Care', 'name_ar' => 'رعاية', 'is_active' => true]);
    foreach (range(1, 14) as $number) {
        publicBlogPost($author, $category, ['title' => 'Leak article '.$number]);
    }

    Illuminate\Pagination\Paginator::defaultView('livewire::tailwind');

    try {
        $this->get('/en/blog')->assertOk()->assertSee('page=2', false)->assertDontSee('wire:click', false);
    } finally {
        Illuminate\Pagination\Paginator::defaultView('pagination::tailwind');
    }
});

it('escapes and caps search input and marks search results noindex', function (): void {
    $author = User::factory()->create();
    $category = BlogCategory::query()->create(['slug' => 'care', 'name_en' => 'Care', 'name_ar' => 'رعاية', 'is_active' => true]);
    publicBlogPost($author, $category, ['title' => 'A 100% useful guide']);

    $response = $this->get('/en/blog?q='.urlencode('%_ <script>alert(1)</script>'));
    $response->assertOk()
        ->assertSee('<meta name="robots" content="noindex,follow">', false)
        ->assertDontSee('<script>alert(1)</script>', false);
});

it('maps locale switching and hreflang only to a published translation', function (): void {
    $author = User::factory()->create();
    $category = BlogCategory::query()->create(['slug' => 'care', 'name_en' => 'Care', 'name_ar' => 'رعاية', 'is_active' => true]);
    $group = (string) Str::uuid();
    $english = publicBlogPost($author, $category, ['title' => 'Translated guide', 'translation_group_id' => $group]);

    $without = $this->get('/en/blog/'.$english->slug)->assertOk();
    $without->assertSee('href="'.route('blog.index', ['locale' => 'ar']).'"', false)
        ->assertDontSee('<link rel="alternate" hreflang="ar"', false);

    $arabic = publicBlogPost($author, $category, ['locale' => 'ar', 'title' => 'الدليل المترجم', 'translation_group_id' => $group]);
    $with = $this->get('/en/blog/'.$english->slug)->assertOk();
    $with->assertSee('href="'.route('blog.show', ['locale' => 'ar', 'slug' => $arabic->slug]).'"', false)
        ->assertSee('hreflang="ar"', false);
});

it('shows the table of contents only for three headings and renders faqs', function (): void {
    $author = User::factory()->create();
    $category = BlogCategory::query()->create(['slug' => 'care', 'name_en' => 'Care', 'name_ar' => 'رعاية', 'is_active' => true]);
    $withToc = publicBlogPost($author, $category, ['title' => 'Three headings']);
    $withoutToc = publicBlogPost($author, $category, ['title' => 'Two headings', 'body' => "## One\n\nText\n\n## Two\n\nText"]);

    $this->get('/en/blog/'.$withToc->slug)->assertOk()
        ->assertSee('On this page')
        ->assertSee('tl-article__toc--mobile', false)
        ->assertSee('tl-article__toc-col', false)
        ->assertSee('id="first-section"', false)
        ->assertSee('<details>', false)
        ->assertSee('What should I know?');
    $this->get('/en/blog/'.$withoutToc->slug)->assertOk()->assertDontSee('On this page');
});

it('limits related posts by category and locale and excludes the current post', function (): void {
    $author = User::factory()->create();
    $category = BlogCategory::query()->create(['slug' => 'care', 'name_en' => 'Care', 'name_ar' => 'رعاية', 'is_active' => true]);
    $other = BlogCategory::query()->create(['slug' => 'business', 'name_en' => 'Business', 'name_ar' => 'أعمال', 'is_active' => true]);
    $current = publicBlogPost($author, $category, ['title' => 'Current unique title']);
    $related = publicBlogPost($author, $category, ['title' => 'Related unique title']);
    $wrongLocale = publicBlogPost($author, $category, ['locale' => 'ar', 'title' => 'Wrong locale unique title']);
    $wrongCategory = publicBlogPost($author, $other, ['title' => 'Wrong category unique title']);

    $response = $this->get('/en/blog/'.$current->slug)->assertOk();
    $response->assertSee($related->title)
        ->assertDontSee($wrongLocale->title)
        ->assertDontSee($wrongCategory->title);
    expect(app(\App\Domains\Blog\Services\PublicBlogService::class)->related($current)->modelKeys())
        ->toContain($related->id)
        ->not->toContain($current->id);
});

it('renders responsive image attributes and no Filament or editor assets', function (): void {
    $author = User::factory()->create();
    $category = BlogCategory::query()->create(['slug' => 'care', 'name_en' => 'Care', 'name_ar' => 'رعاية', 'is_active' => true]);
    $post = publicBlogPost($author, $category);

    $index = $this->get('/en/blog')->assertOk();
    $index->assertSee('width="1600"', false)->assertSee('height="1067"', false)
        ->assertSee('srcset=', false)->assertSee('loading="lazy"', false);
    $article = $this->get('/en/blog/'.$post->slug)->assertOk();
    $article->assertSee('fetchpriority="high"', false)
        ->assertDontSee('loading="lazy"', false)
        ->assertDontSee('/vendor/filament', false)
        ->assertDontSee('markdown-editor', false);
});

it('renders the category row, post grid, featured image sizes and a single high priority image', function (): void {
    $author = User::factory()->create();
    $category = BlogCategory::query()->create(['slug' => 'care', 'name_en' => 'Care', 'name_ar' => 'رعاية', 'is_active' => true]);
    foreach (range(1, 3) as $n) {
        publicBlogPost($author, $category, ['title' => 'Grid article '.$n]);
    }

    $html = $this->get('/en/blog')->assertOk()->getContent();

    expect($html)->toContain('class="tl-blog-categories"')
        ->and($html)->toContain('aria-current="page"')
        ->and($html)->toContain('class="tl-blog-grid"')
        ->and($html)->toContain('sizes="(min-width: 900px) 55vw, 100vw"')                         // featured
        ->and($html)->toContain('sizes="(min-width: 1024px) 380px, (min-width: 640px) 50vw, 100vw"') // cards
        ->and($html)->toContain('src="'.asset('js/blog.js'))->and($html)->toContain('defer')
        ->and(substr_count($html, 'fetchpriority="high"'))->toBe(0)
        ->and($html)->toContain('width="')->and($html)->toContain('height="')
        ->and($html)->not->toContain('livewire')->not->toContain('js/filament/filament')->not->toContain('css/filament/filament');

    // Headings never skip: h1 → h2 (featured, latest, close) → h3 (cards).
    expect(substr_count($html, '<h1'))->toBe(1)
        ->and($html)->toContain('<h3>Grid article');
});

it('renders the article with a collapsible mobile contents block, a desktop contents column and one eager cover', function (): void {
    $author = User::factory()->create();
    $category = BlogCategory::query()->create(['slug' => 'care', 'name_en' => 'Care', 'name_ar' => 'رعاية', 'is_active' => true]);
    $post = publicBlogPost($author, $category, ['title' => 'Layout article']);

    $html = $this->get('/en/blog/'.$post->slug)->assertOk()->getContent();

    expect($html)->toContain('<details class="tl-article__toc tl-article__toc--mobile">')
        ->and($html)->toContain('<summary>On this page</summary>')
        ->and($html)->toContain('class="tl-article__toc-col"')
        ->and($html)->toContain('sizes="(min-width: 1220px) 1076px, 100vw"')
        ->and(substr_count($html, 'fetchpriority="high"'))->toBe(1)
        ->and($html)->toContain('class="tl-article__faq"');
});

it('wraps markdown tables in a scroll region with a hint', function (): void {
    $author = User::factory()->create();
    $category = BlogCategory::query()->create(['slug' => 'care', 'name_en' => 'Care', 'name_ar' => 'رعاية', 'is_active' => true]);
    $post = publicBlogPost($author, $category, ['title' => 'Table article', 'body' => "## One\n\n| A | B |\n|---|---|\n| 1 | 2 |\n\n## Two\n\nx\n\n## Three\n\nx"]);

    $html = $this->get('/en/blog/'.$post->slug)->assertOk()->getContent();

    expect(substr_count($html, 'class="tl-article__table-scroll"'))->toBe(1)
        ->and($html)->toContain('class="tl-article__table-hint"')->toContain('Swipe to see the whole table')
        ->and($html)->toContain('role="region"');
});

it('renders Arabic with rtl direction and the Arabic labels', function (): void {
    $author = User::factory()->create();
    $category = BlogCategory::query()->create(['slug' => 'care', 'name_en' => 'Care', 'name_ar' => 'رعاية', 'is_active' => true]);
    $post = publicBlogPost($author, $category, ['locale' => 'ar', 'title' => 'مقال عربي']);

    $this->get('/ar/blog')->assertOk()->assertSee('dir="rtl"', false)->assertSee('رعاية');
    $this->get('/ar/blog/'.$post->slug)->assertOk()->assertSee('dir="rtl"', false)->assertSee('في هذه الصفحة');
});

it('uses a compact pagination that works without Tailwind classes', function (): void {
    $author = User::factory()->create();
    $category = BlogCategory::query()->create(['slug' => 'care', 'name_en' => 'Care', 'name_ar' => 'رعاية', 'is_active' => true]);
    foreach (range(1, 40) as $n) {
        publicBlogPost($author, $category, ['title' => 'Many '.$n]);
    }

    $html = $this->get('/en/blog?page=2')->assertOk()->getContent();

    expect($html)->toContain('class="tl-pagination"')->toContain('rel="prev"')->toContain('rel="next"')
        ->and($html)->toContain('tl-pagination__item--status')
        ->and($html)->not->toContain('wire:click');
});

it('keeps blog.css free of physical left/right properties', function (): void {
    $css = file_get_contents(public_path('css/filament/public/blog.css'));
    $css = preg_replace('#/\*.*?\*/#s', '', $css);

    expect(preg_match_all('/(?<![-\w])(?:margin|padding|border|border-radius)-(?:left|right)\b|(?<![-\w])(?:left|right)\s*:|text-align\s*:\s*(?:left|right)|float\s*:\s*(?:left|right)|(?:top|bottom)-(?:left|right)-radius/i', $css, $matches))
        ->toBe(0, 'Physical properties found: '.implode(', ', $matches[0]));
});
