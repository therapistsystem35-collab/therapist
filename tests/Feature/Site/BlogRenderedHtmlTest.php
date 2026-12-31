<?php

declare(strict_types=1);

use App\Core\Render\Interface\IRenderer;
use App\Domains\Blog\Enums\BlogImageRole;
use App\Domains\Blog\Enums\BlogPostStatus;
use App\Domains\Blog\Models\BlogCategory;
use App\Domains\Blog\Models\BlogPost;
use App\Domains\Blog\Models\BlogPostImage;
use App\Domains\Users\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

require_once dirname(__DIR__, 2).'/Support/BlogPosts.php';

/*
|--------------------------------------------------------------------------
| Blog pages, real HTML (Track C)
|--------------------------------------------------------------------------
|
| The markup checks the Blade-era blog tests made, against the HTML the Node renderer
| returns for `blog.index` and `blog.article`. The default run (FakeRenderer) checks the
| props instead, in tests/Feature/Public/Blog*Test.php.
|
*/

require_once dirname(__DIR__, 2).'/Support/SeoFacts.php';

beforeEach(function (): void {
    if ((string) config('renderer.token') === '') {
        $this->markTestSkipped('RENDERER_TOKEN is not set: no renderer to test against.');
    }

    config(['renderer.fake' => false, 'app.url' => 'https://theralink.test', 'blog.arabic_enabled' => true]);
    app()->forgetInstance(IRenderer::class);
    Cache::flush();
    $this->withoutVite();

    $this->author = User::factory()->create();
    $this->category = BlogCategory::query()->create(['slug' => 'care', 'name_en' => 'Care', 'name_ar' => 'رعاية', 'is_active' => true]);
});

function renderedBlogPost(User $author, BlogCategory $category, array $overrides = []): BlogPost
{
    static $sequence = 0;
    $sequence++;
    $title = $overrides['title'] ?? "Rendered article {$sequence}";

    $post = createBlogPost(array_merge([
        'uuid' => (string) Str::uuid(),
        'translation_group_id' => (string) Str::uuid(),
        'locale' => 'en',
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

/**
 * @return list<array<string, mixed>>
 */
function renderedBlogJsonLd(string $html): array
{
    preg_match_all('#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', $html, $matches);

    return array_map(static fn (string $json): array => json_decode($json, true, 512, JSON_THROW_ON_ERROR), $matches[1]);
}

it('renders the index with one h1, the category row, the featured post and the card grid', function (): void {
    foreach (range(1, 3) as $n) {
        renderedBlogPost($this->author, $this->category, ['title' => 'Grid article '.$n]);
    }

    $html = (string) $this->get('/en/blog')->assertOk()->getContent();
    $document = seoDocument($html);

    expect(substr_count($html, '<h1'))->toBe(1)
        ->and($html)->toContain('class="tl-blog-categories"')->toContain('<body class="tl-blog-page">')
        ->and($html)->toContain('aria-current="page"')
        ->and($html)->toContain('class="tl-blog-grid"')->toContain('tl-blog-card__image')
        ->and($html)->toContain('sizes="(min-width: 900px) 55vw, 100vw"')
        ->and($html)->toContain('sizes="(min-width: 1024px) 380px, (min-width: 640px) 50vw, 100vw"')
        ->and($document->querySelectorAll('main img[srcset][width="1600"][height="1067"][loading="lazy"]')->length)->toBeGreaterThan(0)
        ->and($document->querySelectorAll('img[fetchpriority="high"]')->length)->toBe(0)
        ->and($html)->toContain('Grid article 2');
})->group('renderer');

it('renders the article contents, faq, one eager cover and the wide table region', function (): void {
    $post = renderedBlogPost($this->author, $this->category, [
        'title' => 'Layout article',
        'body' => "## One\n\n| A | B |\n|---|---|\n| 1 | 2 |\n\n## Two\n\nx\n\n## Three\n\nx",
    ]);

    $html = (string) $this->get('/en/blog/'.$post->slug)->assertOk()->getContent();
    $text = seoBodyText($html);
    $document = seoDocument($html);

    expect(substr_count($html, '<h1'))->toBe(1)
        ->and(substr_count($text, 'On this page'))->toBe(1)
        ->and($html)->toContain('<details class="tl-article__toc tl-article__toc--mobile"')->toContain('href="#one"')
        ->and($html)->toContain('<body class="tl-blog-page tl-blog-article-page">')->toContain('tl-article__toc--mobile')->not->toContain('tl-article__toc-col')
        ->and($html)->toContain('literata-latin-wght-normal.woff2')
        ->and($html)->toContain('sizes="(min-width: 1220px) 1076px, 100vw"')
        ->and($document->querySelectorAll('img[fetchpriority="high"]')->length)->toBe(1)
        ->and($document->querySelectorAll('img[fetchpriority="high"][loading]')->length)->toBe(0)
        ->and($html)->toContain('tl-article__faq')->toContain('<details')->toContain('What should I know?')
        ->and($document->querySelectorAll('[data-blog-table-scroll][role="region"][tabindex="0"]')->length)->toBe(1)
        ->and($document->querySelectorAll('[data-blog-table-hint][aria-hidden="true"]')->length)->toBe(1)
        ->and($text)->toContain('Swipe to see the whole table');
})->group('renderer');

it('drops the contents block below three headings', function (): void {
    $post = renderedBlogPost($this->author, $this->category, ['title' => 'Two headings', 'body' => "## One\n\nText\n\n## Two\n\nText"]);

    expect(seoBodyText((string) $this->get('/en/blog/'.$post->slug)->assertOk()->getContent()))->not->toContain('On this page');
})->group('renderer');

it('links pagination pages with rel prev and next', function (): void {
    foreach (range(1, 40) as $n) {
        renderedBlogPost($this->author, $this->category, ['title' => 'Many '.$n]);
    }

    $html = (string) $this->get('/en/blog?page=2')->assertOk()->getContent();

    expect($html)->toContain('rel="prev"')->toContain('rel="next"')->toContain('page=3')
        ->and(seoBodyText($html))->toContain('Page 2 of 4');
})->group('renderer');

it('renders Arabic pages right to left with the Arabic labels', function (): void {
    $post = renderedBlogPost($this->author, $this->category, ['locale' => 'ar', 'title' => 'مقال عربي']);

    $index = (string) $this->get('/ar/blog')->assertOk()->getContent();
    expect($index)->toContain('dir="rtl"')->and(seoBodyText($index))->toContain('رعاية');

    $article = (string) $this->get('/ar/blog/'.$post->slug)->assertOk()->getContent();
    expect($article)->toContain('dir="rtl"')->and(seoBodyText($article))->toContain('في هذه الصفحة')
        ->and($index)->toContain('ibm-plex-sans-arabic-wght-normal.woff2')
        ->and($article)->not->toContain('literata');
})->group('renderer');

it('marks search results noindex and escapes the query', function (): void {
    renderedBlogPost($this->author, $this->category, ['title' => 'A 100% useful guide']);

    $html = (string) $this->get('/en/blog?q='.urlencode('%_ <script>alert(1)</script>'))->assertOk()->getContent();

    expect(seoFacts($html)['robots'])->toBe('noindex,follow')
        ->and($html)->not->toContain('<script>alert(1)</script>');
})->group('renderer');

it('prints hreflang only for a published translation and only while the Arabic blog is on', function (): void {
    $group = (string) Str::uuid();
    $english = renderedBlogPost($this->author, $this->category, ['title' => 'Translated guide', 'translation_group_id' => $group]);

    expect(seoFacts((string) $this->get('/en/blog/'.$english->slug)->getContent())['hreflang'])->not->toHaveKey('ar');

    $arabic = renderedBlogPost($this->author, $this->category, ['locale' => 'ar', 'title' => 'الدليل المترجم', 'translation_group_id' => $group]);
    expect(seoFacts((string) $this->get('/en/blog/'.$english->slug)->getContent())['hreflang']['ar'])
        ->toBe(route('blog.show', ['locale' => 'ar', 'slug' => $arabic->slug]));

    config(['blog.arabic_enabled' => false]);
    Cache::flush();
    $html = (string) $this->get('/en/blog/'.$english->slug)->getContent();
    expect(seoFacts($html)['hreflang'])->toBe([])->and($html)->not->toContain('/ar/blog');
})->group('renderer');

it('prints the article and collection structured data', function (): void {
    $post = renderedBlogPost($this->author, $this->category, ['content_updated_at' => now()]);

    $article = renderedBlogJsonLd((string) $this->get('/en/blog/'.$post->slug)->assertOk()->getContent());
    $posting = collect($article)->firstWhere('@type', 'BlogPosting');
    expect(collect($article)->pluck('@type')->sort()->values()->all())->toBe(['BlogPosting', 'BreadcrumbList', 'FAQPage', 'Organization'])
        ->and($posting['@context'])->toBe('https://schema.org')
        ->and($posting['publisher']['@id'])->toBe('https://theralink.test/#organization')
        ->and($posting['publisher']['sameAs'])->toContain('https://www.instagram.com/theralink.lb');

    $index = renderedBlogJsonLd((string) $this->get('/en/blog')->assertOk()->getContent());
    expect(collect($index)->pluck('@type')->sort()->values()->all())->toBe(['CollectionPage', 'Organization']);
})->group('renderer');
